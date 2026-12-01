<?php

namespace App\Domains\AgentRuntime\Services;

use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Exceptions\CalendarUnavailableException;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * The app's checks around a client's website tool: which inputs are sent, and the calendar backup for bookings.
 */
class McpToolRunner
{
    /** Inputs that identify the customer. Their value always comes from WhatsApp, never from the model. */
    private const PHONE_ARGUMENT = '/^(customer|contact|user|client|patient|guest)?_?(phone|mobile|whatsapp|wa_?id|msisdn)(_?(number|no))?$/i';

    public const CALENDAR_FREE = 'free';

    public const CALENDAR_BUSY = 'busy';

    public const CALENDAR_UNKNOWN = 'unknown';

    public function __construct(private ExternalCalendarService $calendar) {}

    /**
     * Keep only the inputs the tool declares and put the customer's own number into identity inputs.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{arguments: array<string, mixed>, missing: array<int, string>}
     */
    public function prepareArguments(AgentTool $tool, array $arguments, string $contactPhone): array
    {
        $declared = $tool->argumentNames();

        if ($declared !== []) {
            $arguments = array_intersect_key($arguments, array_flip($declared));
        }

        foreach ($declared as $name) {
            if (preg_match(self::PHONE_ARGUMENT, $name) === 1) {
                $arguments[$name] = $contactPhone;
            }
        }

        $required = array_filter((array) ($tool->input_schema['required'] ?? []), 'is_string');
        $missing = array_values(array_filter(
            $required,
            fn (string $name): bool => ! array_key_exists($name, $arguments) || $arguments[$name] === '' || $arguments[$name] === null,
        ));

        return ['arguments' => $arguments, 'missing' => $missing];
    }

    /**
     * When the booking starts and ends, read from the inputs the client marked as date and time.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function bookingWindow(AgentTool $tool, array $arguments, Business $business): ?array
    {
        $date = $this->scalar($arguments, $tool->date_argument);
        $time = $this->scalar($arguments, $tool->time_argument);

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date) !== 1) {
            return null;
        }

        $value = $time !== '' ? substr($date, 0, 10)." {$time}" : $date;

        // A date without a time of day is not enough to check the calendar.
        if (preg_match('/\d{1,2}(:\d{2}|\s?[ap]m)/i', substr($value, 10)) !== 1) {
            return null;
        }

        try {
            $timezone = $business->timezone ?: 'UTC';
            $start = CarbonImmutable::parse($value, $timezone)->setTimezone($timezone);
        } catch (Throwable) {
            return null;
        }

        return [$start, $start->addMinutes(max(5, $tool->duration_minutes))];
    }

    /**
     * The calendar backup: never let the website tool book over something the calendar shows as busy.
     * Without a connected calendar the website is the only record, so the booking may go ahead.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function calendarState(AgentTool $tool, array $arguments, Business $business): string
    {
        if ($tool->kind !== ToolKind::Booking || ! $this->calendar->hasConnectedCalendar($business)) {
            return self::CALENDAR_FREE;
        }

        $window = $this->bookingWindow($tool, $arguments, $business);

        if ($window === null) {
            return self::CALENDAR_UNKNOWN;
        }

        [$start, $end] = $window;
        $dayStart = $start->startOfDay();

        try {
            $busy = $this->calendar->busyIntervalsForDate($business, $start->toDateString());
        } catch (CalendarUnavailableException) {
            return self::CALENDAR_UNKNOWN;
        }

        $from = (int) $dayStart->diffInMinutes($start);
        $to = (int) $dayStart->diffInMinutes($end);

        foreach ($busy as $interval) {
            if ($interval['start_minutes'] < $to && $from < $interval['end_minutes']) {
                return self::CALENDAR_BUSY;
            }
        }

        return self::CALENDAR_FREE;
    }

    /**
     * Add a confirmed website booking to the calendar as a new event.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function addToCalendar(AgentTool $tool, array $arguments, Business $business, string $contactPhone, string $result): bool
    {
        $window = $this->bookingWindow($tool, $arguments, $business);

        return $window !== null && $this->calendar->createGoogleEvent(
            $business,
            Str::headline($tool->name)." - {$contactPhone}",
            "Booked through your website by the WhatsApp agent.\n".Str::limit($result, 800),
            $window[0],
            $window[1],
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function scalar(array $arguments, ?string $name): string
    {
        $value = $name !== null && $name !== '' ? ($arguments[$name] ?? '') : '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
