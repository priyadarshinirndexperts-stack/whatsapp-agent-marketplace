<?php

namespace App\Domains\Integrations\Connectors;

use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Integrations\Contracts\SchedulingConnectorInterface;
use App\Domains\Integrations\DTOs\ActionResult;
use App\Domains\Integrations\DTOs\BookingSchedule;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Exceptions\CalendarUnavailableException;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Services\BookingRules;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BuiltinClinicSchedulerConnector implements SchedulingConnectorInterface
{
    public function __construct(
        private WebsiteIntegrationService $websiteIntegrations,
        private ExternalCalendarService $externalCalendar,
        private BookingRules $bookingRules,
    ) {}

    /**
     * Check conflict-free available appointment slots for a given date in the workspace timezone.
     */
    public function checkAvailability(Business $business, string $date): ActionResult
    {
        $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', trim($date));
        $timezone = $business->timezone ?: 'UTC';
        $todayLocal = now($timezone)->toDateString();

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== trim($date) || trim($date) < $todayLocal) {
            return new ActionResult(
                succeeded: false,
                externalRef: null,
                message: 'Please provide a valid today or future date (YYYY-MM-DD) to check availability.',
                data: ['date' => $date, 'available_slots' => []],
            );
        }

        $schedule = $this->agentSchedule($business);

        if ($schedule instanceof ActionResult) {
            return $schedule;
        }

        if ($refusal = $this->refuseDate($schedule, trim($date), $todayLocal)) {
            return $refusal;
        }

        try {
            $availableSlots = $this->availableSlotsForDate($business, trim($date));
        } catch (CalendarUnavailableException) {
            return $this->calendarUnavailable();
        }

        if ($availableSlots === []) {
            return new ActionResult(
                succeeded: true,
                externalRef: null,
                message: "All slots on {$date} are currently booked or past.",
                data: ['date' => $date, 'available_slots' => []],
            );
        }

        return new ActionResult(
            succeeded: true,
            externalRef: null,
            message: "Available slots on {$date}: ".implode(', ', $availableSlots).'.',
            data: ['date' => $date, 'available_slots' => $availableSlots],
        );
    }

    /**
     * Create a verified agent booking while preventing exact, overlapping, external-calendar, and past-time conflicts.
     *
     * @param  array{patient_name?: string, patient_phone?: string, service_name?: string, scheduled_date?: string, scheduled_time?: string, duration_minutes?: int, notes?: string}  $details
     */
    public function createBooking(Business $business, InstalledAgent $agent, array $details): ActionResult
    {
        $requiresApproval = (bool) data_get($agent->config, 'permitted_actions.require_staff_approval_for_confirmations', true);

        return $this->persistBooking($business, $agent, $details, $requiresApproval, 'whatsapp_agent');
    }

    /**
     * Move a customer's booking to another bookable slot, under the same rules as a new agent booking.
     */
    public function rescheduleBooking(
        Business $business,
        InstalledAgent $agent,
        Appointment $appointment,
        string $date,
        string $time,
    ): ActionResult {
        $date = trim($date);
        $time = $this->normalizeTime(trim($time));
        $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        $nowLocal = now($business->timezone ?: 'UTC');
        $today = $nowLocal->toDateString();

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date || $date < $today || $this->timeToMinutes($time) === null) {
            return new ActionResult(false, null, 'Please tell me the new date (today or later) and time for your booking.');
        }

        $schedule = $this->agentSchedule($business);

        if ($schedule instanceof ActionResult) {
            return $schedule;
        }

        if ($refusal = $this->refuseDate($schedule, $date, $today)) {
            return $refusal;
        }

        try {
            $externalBusy = $this->externalCalendar->busyIntervalsForDate($business, $date);
        } catch (CalendarUnavailableException) {
            return $this->calendarUnavailable();
        }

        $requiresApproval = (bool) data_get($agent->config, 'permitted_actions.require_staff_approval_for_confirmations', true);

        $result = DB::transaction(function () use ($business, $appointment, $date, $time, $today, $nowLocal, $schedule, $externalBusy, $requiresApproval): ActionResult {
            $otherBookings = Appointment::query()
                ->where('business_id', $business->getKey())
                ->whereKeyNot($appointment->getKey())
                ->whereDate('scheduled_date', $date)
                ->where('status', '!=', AppointmentStatus::Cancelled->value)
                ->lockForUpdate()
                ->get(['id', 'scheduled_time', 'duration_minutes', 'source']);

            $duration = (int) ($appointment->duration_minutes ?: $schedule->slotMinutes);
            $start = (int) $this->timeToMinutes($time);

            if (! in_array($time, $schedule->slotsOn(CarbonImmutable::parse($date)), true)
                || ($date === $today && $time <= $nowLocal->format('H:i'))
                || $this->hasIntervalConflict($otherBookings, $externalBusy, $start, $start + $duration, $business)) {
                $openSlots = $this->filterAvailableSlots($business, $schedule, $date, $otherBookings, $externalBusy, $duration);

                return new ActionResult(
                    succeeded: false,
                    externalRef: null,
                    message: "{$time} on {$date} is not available, so your booking is unchanged.".$this->describeOpenSlots($date, $openSlots),
                    data: ['conflict' => true, 'available_slots' => $openSlots],
                );
            }

            $appointment->update([
                'scheduled_date' => $date,
                'scheduled_time' => $time,
                'status' => $requiresApproval ? AppointmentStatus::PendingApproval : AppointmentStatus::Confirmed,
            ]);

            return new ActionResult(
                succeeded: true,
                externalRef: $appointment->reference_code,
                message: $requiresApproval
                    ? "Your booking {$appointment->reference_code} is moved to {$date} at {$time}, pending team confirmation."
                    : "Your booking {$appointment->reference_code} is moved to {$date} at {$time} and confirmed.",
                data: ['appointment_id' => $appointment->getKey()],
            );
        });

        if ($result->succeeded) {
            // The old calendar event is removed; a confirmed booking gets a new one, a pending one after approval.
            $this->externalCalendar->deleteAppointmentFromGoogle($business, $appointment);

            if ($appointment->status === AppointmentStatus::Confirmed) {
                $this->externalCalendar->pushAppointmentToGoogle($business, $appointment);
            }

            $this->websiteIntegrations->dispatchAppointmentEvent($business, 'appointment.updated', $appointment);
        }

        return $result;
    }

    /**
     * Cancel a customer's booking, remove its calendar event, and close any approval waiting on it.
     */
    public function cancelBooking(Business $business, Appointment $appointment): ActionResult
    {
        $when = "{$appointment->scheduled_date?->format('Y-m-d')} at {$appointment->scheduled_time}";

        $this->websiteIntegrations->updateAppointmentStatus($business, $appointment->getKey(), AppointmentStatus::Cancelled);

        ActionApproval::query()
            ->where('appointment_id', $appointment->getKey())
            ->where('status', ApprovalStatus::Pending->value)
            ->update(['status' => ApprovalStatus::Expired->value, 'review_notes' => 'Cancelled by the customer.']);

        return new ActionResult(
            succeeded: true,
            externalRef: $appointment->reference_code,
            message: "Your booking {$appointment->reference_code} on {$when} is cancelled.",
            data: ['appointment_id' => $appointment->getKey()],
        );
    }

    /**
     * Record a manual staff walk-in booking or slot block with the same conflict and calendar sync guards.
     *
     * @param  array{patient_name?: string, patient_phone?: string, service_name?: string, scheduled_date?: string, scheduled_time?: string, duration_minutes?: int, source?: string, notes?: string}  $details
     */
    public function createManualBooking(Business $business, array $details): ActionResult
    {
        $candidateSource = (string) ($details['source'] ?? 'walk_in');
        $source = in_array($candidateSource, ['walk_in', 'manual_block'], true)
            ? $candidateSource
            : 'walk_in';

        return $this->persistBooking($business, null, $details, false, $source);
    }

    /**
     * Validate inputs, enforce local + external calendar overlap checks, and create the booking atomically.
     *
     * @param  array{patient_name?: string, patient_phone?: string, service_name?: string, scheduled_date?: string, scheduled_time?: string, duration_minutes?: int, notes?: string}  $details
     */
    private function persistBooking(
        Business $business,
        ?InstalledAgent $agent,
        array $details,
        bool $requiresApproval,
        string $source,
    ): ActionResult {
        $patientName = trim((string) ($details['patient_name'] ?? ''));
        $patientPhone = trim((string) ($details['patient_phone'] ?? ''));
        $serviceName = trim((string) ($details['service_name'] ?? ''));
        $scheduledDate = trim((string) ($details['scheduled_date'] ?? ''));
        $scheduledTime = $this->normalizeTime(trim((string) ($details['scheduled_time'] ?? '')));

        if ($patientName === '' || $patientPhone === '' || $serviceName === '' || $scheduledDate === '' || $scheduledTime === '') {
            return new ActionResult(
                succeeded: false,
                externalRef: null,
                message: 'Missing required booking details (customer name, phone, service, date, or time).',
            );
        }

        $requestedStartMinutes = $this->timeToMinutes($scheduledTime);

        if ($requestedStartMinutes === null) {
            return new ActionResult(
                succeeded: false,
                externalRef: null,
                message: "The time \"{$scheduledTime}\" is not valid. Please choose a valid time (for example, 10:30 AM).",
            );
        }

        $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', $scheduledDate);
        $timezone = $business->timezone ?: 'UTC';
        $nowLocal = now($timezone);
        $todayLocal = $nowLocal->toDateString();

        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $scheduledDate || $scheduledDate < $todayLocal) {
            return new ActionResult(
                succeeded: false,
                externalRef: null,
                message: 'Please provide a valid today or future date (YYYY-MM-DD) for the booking.',
            );
        }

        // Staff entering walk-ins or blocks may book outside the published hours; the AI agent may not.
        $isAgentBooking = $source === 'whatsapp_agent';
        $schedule = $isAgentBooking ? $this->agentSchedule($business) : $this->bookingRules->scheduleFor($business);

        if ($schedule instanceof ActionResult) {
            return $schedule;
        }

        if ($isAgentBooking && $refusal = $this->refuseDate($schedule, $scheduledDate, $todayLocal)) {
            return $refusal;
        }

        $calendarWarning = '';

        try {
            $externalBusy = $this->externalCalendar->busyIntervalsForDate($business, $scheduledDate);
        } catch (CalendarUnavailableException) {
            if ($isAgentBooking) {
                return $this->calendarUnavailable();
            }

            $externalBusy = [];
            $calendarWarning = ' Your connected calendar could not be read, so please check it for clashes.';
        }

        if ($isAgentBooking && ! in_array($scheduledTime, $schedule->slotsOn(CarbonImmutable::parse($scheduledDate)), true)) {
            $openSlots = $this->openSlots($business, $schedule, $scheduledDate, $externalBusy);

            return new ActionResult(
                succeeded: false,
                externalRef: null,
                message: "{$scheduledTime} is not a bookable time.".$this->describeOpenSlots($scheduledDate, $openSlots),
                data: ['conflict' => true, 'available_slots' => $openSlots],
            );
        }

        if ($scheduledDate === $todayLocal && $scheduledTime <= $nowLocal->format('H:i')) {
            $remainingToday = $schedule !== null ? $this->openSlots($business, $schedule, $scheduledDate, $externalBusy) : [];
            $suggestion = $remainingToday !== []
                ? ' Remaining open slots today: '.implode(', ', $remainingToday).'.'
                : ' No open slots remain for today—please choose another date.';

            return new ActionResult(
                succeeded: false,
                externalRef: null,
                message: "The {$scheduledTime} slot today has already passed.{$suggestion}",
                data: ['conflict' => true, 'available_slots' => $remainingToday],
            );
        }

        $maxDuration = $source === 'manual_block' ? 1440 : 180;
        $defaultDuration = $schedule?->slotMinutes ?? BookingSchedule::DEFAULT_SLOT_MINUTES;
        $durationMinutes = $isAgentBooking
            ? $defaultDuration
            : max(15, min($maxDuration, (int) ($details['duration_minutes'] ?? $defaultDuration)));
        $requestedEndMinutes = $requestedStartMinutes + $durationMinutes;

        $txResult = DB::transaction(function () use (
            $business,
            $agent,
            $patientName,
            $patientPhone,
            $serviceName,
            $scheduledDate,
            $scheduledTime,
            $durationMinutes,
            $requestedStartMinutes,
            $requestedEndMinutes,
            $requiresApproval,
            $source,
            $externalBusy,
            $details,
            $schedule
        ): array {
            $activeBookings = Appointment::query()
                ->where('business_id', $business->getKey())
                ->whereDate('scheduled_date', $scheduledDate)
                ->where('status', '!=', AppointmentStatus::Cancelled->value)
                ->lockForUpdate()
                ->get(['id', 'scheduled_time', 'duration_minutes', 'source']);

            if ($this->hasIntervalConflict($activeBookings, $externalBusy, $requestedStartMinutes, $requestedEndMinutes, $business)) {
                $openSlots = $schedule !== null
                    ? $this->filterAvailableSlots($business, $schedule, $scheduledDate, $activeBookings, $externalBusy, $durationMinutes)
                    : [];
                $suggestion = $openSlots !== []
                    ? ' Open slots on '.$scheduledDate.': '.implode(', ', $openSlots).'.'
                    : " No open slots remain on {$scheduledDate}.";

                return [
                    'appointment' => null,
                    'result' => new ActionResult(
                        succeeded: false,
                        externalRef: null,
                        message: "The {$scheduledTime} slot on {$scheduledDate} is already booked or overlaps an existing booking.{$suggestion}",
                        data: ['conflict' => true, 'available_slots' => $openSlots],
                    ),
                ];
            }

            $status = $requiresApproval
                ? AppointmentStatus::PendingApproval
                : AppointmentStatus::Confirmed;

            $referenceCode = 'APT-'.strtoupper(Str::random(6));

            $appointment = Appointment::query()->create([
                'business_id' => $business->getKey(),
                'installed_agent_id' => $agent?->getKey(),
                'reference_code' => $referenceCode,
                'patient_name' => $patientName,
                'patient_phone' => $patientPhone,
                'service_name' => $serviceName,
                'scheduled_date' => $scheduledDate,
                'scheduled_time' => $scheduledTime,
                'duration_minutes' => $durationMinutes,
                'status' => $status,
                'source' => $source,
                'notes' => isset($details['notes']) ? (string) $details['notes'] : null,
            ]);

            $this->websiteIntegrations->dispatchAppointmentEvent($business, 'appointment.created', $appointment);

            [$bookingNoun, $confirmLabel] = match ($business->industry) {
                'Healthcare & Clinics' => ['Appointment', 'clinic staff confirmation'],
                'Real Estate' => ['Site visit', 'property advisor confirmation'],
                default => ['Booking', 'team confirmation'],
            };
            $subject = $business->industry === 'Real Estate' ? " to {$serviceName}" : '';

            return [
                'appointment' => $appointment,
                'result' => new ActionResult(
                    succeeded: true,
                    externalRef: $appointment->reference_code,
                    message: $requiresApproval
                        ? "{$bookingNoun} request {$appointment->reference_code}{$subject} recorded for {$scheduledDate} at {$scheduledTime} ({$durationMinutes} min, pending {$confirmLabel})."
                        : "{$bookingNoun} {$appointment->reference_code}{$subject} confirmed for {$scheduledDate} at {$scheduledTime} ({$durationMinutes} min).",
                    data: [
                        'appointment_id' => $appointment->getKey(),
                        'reference_code' => $appointment->reference_code,
                        'status' => $status->value,
                        'duration_minutes' => $durationMinutes,
                    ],
                ),
            ];
        });

        if ($calendarWarning !== '' && $txResult['result']->succeeded) {
            $txResult['result']->message .= $calendarWarning;
        }

        $createdAppointment = $txResult['appointment'];

        if ($createdAppointment instanceof Appointment && $createdAppointment->status === AppointmentStatus::Confirmed) {
            $this->externalCalendar->pushAppointmentToGoogle($business, $createdAppointment);
        }

        return $txResult['result'];
    }

    /**
     * Compute conflict-free and non-expired slots for a given date. Empty when opening hours are not established.
     *
     * @return array<int, string>
     *
     * @throws CalendarUnavailableException
     */
    public function availableSlotsForDate(Business $business, string $date): array
    {
        $schedule = $this->bookingRules->scheduleFor($business);

        if ($schedule === null || ! $schedule->isOpenOn(CarbonImmutable::parse($date))) {
            return [];
        }

        return $this->openSlots($business, $schedule, $date, $this->externalCalendar->busyIntervalsForDate($business, $date));
    }

    /**
     * The schedule an agent booking must follow, or the reason staff have to handle it instead.
     */
    private function agentSchedule(Business $business): BookingSchedule|ActionResult
    {
        $schedule = $this->bookingRules->scheduleFor($business);

        if ($schedule === null) {
            return $this->needsStaff('Opening hours are not clearly stated in the approved business data, so a team member needs to confirm the time.');
        }

        if (! $this->bookingRules->hasRequiredCalendar($business)) {
            return $this->needsStaff('No calendar is connected, so a team member needs to confirm the time.');
        }

        return $schedule;
    }

    /**
     * Free slots for a date, given the external calendar's busy times.
     *
     * @param  array<int, array{start_minutes: int, end_minutes: int}>  $externalBusy
     * @return array<int, string>
     */
    private function openSlots(Business $business, BookingSchedule $schedule, string $date, array $externalBusy): array
    {
        $activeBookings = Appointment::query()
            ->where('business_id', $business->getKey())
            ->whereDate('scheduled_date', $date)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->get(['scheduled_time', 'duration_minutes', 'source']);

        return $this->filterAvailableSlots($business, $schedule, $date, $activeBookings, $externalBusy, $schedule->slotMinutes);
    }

    /**
     * Refusal for a closed day or a date too far ahead, or null when the date can be booked.
     */
    private function refuseDate(BookingSchedule $schedule, string $date, string $today): ?ActionResult
    {
        $day = CarbonImmutable::parse($date);
        $latest = CarbonImmutable::parse($today)->addDays($schedule->maxAdvanceDays);

        if ($day->greaterThan($latest)) {
            $message = "Bookings open up to {$schedule->maxAdvanceDays} days ahead. Please choose a date on or before {$latest->toDateString()}.";
        } elseif (! $schedule->isOpenOn($day)) {
            $message = "We are closed on {$day->format('l')}s, so {$date} cannot be booked.";

            for ($next = $day->addDay(); $next->lessThanOrEqualTo($latest); $next = $next->addDay()) {
                if ($schedule->isOpenOn($next)) {
                    $message .= " The next open day is {$next->format('l')}, {$next->toDateString()}.";

                    break;
                }
            }
        } else {
            return null;
        }

        return new ActionResult(
            succeeded: false,
            externalRef: null,
            message: $message,
            data: ['conflict' => true, 'date' => $date, 'available_slots' => []],
        );
    }

    /**
     * @param  array<int, string>  $openSlots
     */
    private function describeOpenSlots(string $date, array $openSlots): string
    {
        return $openSlots !== []
            ? ' Open slots on '.$date.': '.implode(', ', $openSlots).'.'
            : " No open slots remain on {$date}.";
    }

    private function calendarUnavailable(): ActionResult
    {
        return $this->needsStaff('The connected calendar cannot be read right now, so availability cannot be confirmed.');
    }

    private function needsStaff(string $reason): ActionResult
    {
        return new ActionResult(
            succeeded: false,
            externalRef: null,
            message: $reason,
            data: ['needs_staff' => true, 'available_slots' => []],
        );
    }

    /**
     * Filter configured slots against past time (for today), DB bookings, and external calendar busy intervals.
     *
     * @param  Collection<int, Appointment>  $activeBookings
     * @param  array<int, array{start_minutes: int, end_minutes: int}>  $externalBusy
     * @return array<int, string>
     */
    private function filterAvailableSlots(
        Business $business,
        BookingSchedule $schedule,
        string $date,
        Collection $activeBookings,
        array $externalBusy,
        int $slotDuration,
    ): array {
        $timezone = $business->timezone ?: 'UTC';
        $nowLocal = now($timezone);
        $isToday = $date === $nowLocal->toDateString();
        $nowTime = $nowLocal->format('H:i');

        $available = [];

        foreach ($schedule->slotsOn(CarbonImmutable::parse($date)) as $slot) {
            if ($isToday && $slot <= $nowTime) {
                continue;
            }

            $slotStart = $this->timeToMinutes($slot);

            if ($slotStart === null) {
                continue;
            }

            if ($this->hasIntervalConflict($activeBookings, $externalBusy, $slotStart, $slotStart + $slotDuration, $business)) {
                continue;
            }

            $available[] = $slot;
        }

        return $available;
    }

    /**
     * Determine whether [requestedStart, requestedEnd) overlaps any local booking or external calendar event.
     *
     * @param  Collection<int, Appointment>  $activeBookings
     * @param  array<int, array{start_minutes: int, end_minutes: int}>  $externalBusy
     */
    private function hasIntervalConflict(
        Collection $activeBookings,
        array $externalBusy,
        int $requestedStart,
        int $requestedEnd,
        Business $business,
    ): bool {
        foreach ($externalBusy as $busy) {
            if ($busy['start_minutes'] < $requestedEnd && $requestedStart < $busy['end_minutes']) {
                return true;
            }
        }

        $capacity = $this->bookingRules->capacityFor($business);
        $overlappingBookings = 0;

        foreach ($activeBookings as $existing) {
            $normalizedExisting = $this->normalizeTime(trim((string) $existing->scheduled_time));
            $existingStart = $this->timeToMinutes($normalizedExisting);

            if ($existingStart === null) {
                continue;
            }

            $existingDuration = max(15, (int) ($existing->duration_minutes ?: BookingSchedule::DEFAULT_SLOT_MINUTES));
            $existingEnd = $existingStart + $existingDuration;

            if ($existingStart < $requestedEnd && $requestedStart < $existingEnd) {
                if ($existing->source === 'manual_block') {
                    return true;
                }

                $overlappingBookings++;

                if ($overlappingBookings >= $capacity) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Convert HH:MM 24-hour time into minutes since midnight, returning null if out of range.
     */
    private function timeToMinutes(string $time): ?int
    {
        if (preg_match('/^(\d{2}):(\d{2})$/', $time, $matches) !== 1) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            return null;
        }

        return ($hour * 60) + $minute;
    }

    /**
     * Normalize 12h or 24h time strings into zero-padded HH:MM format.
     */
    private function normalizeTime(string $time): string
    {
        if (preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)$/i', $time, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) ($matches[2] ?? '0');
            $meridiem = strtolower($matches[3]);

            if ($hour < 1 || $hour > 12 || $minute > 59) {
                return $time;
            }

            if ($meridiem === 'pm' && $hour < 12) {
                $hour += 12;
            } elseif ($meridiem === 'am' && $hour === 12) {
                $hour = 0;
            }

            return sprintf('%02d:%02d', $hour, $minute);
        }

        if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];

            if ($hour > 23 || $minute > 59) {
                return $time;
            }

            return sprintf('%02d:%02d', $hour, $minute);
        }

        return $time;
    }
}
