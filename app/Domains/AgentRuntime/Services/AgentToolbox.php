<?php

namespace App\Domains\AgentRuntime\Services;

use App\Domains\AgentRuntime\DTOs\ToolOutcome;
use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\AgentRuntime\Models\AgentTaskStep;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Inbox\Services\ApprovalService;
use App\Domains\Integrations\Connectors\BuiltinClinicSchedulerConnector;
use App\Domains\Integrations\DTOs\ActionResult;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Exceptions\McpException;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\KnowledgeHub\Services\KnowledgeRetriever;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Services\WorkspaceNotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The actions an agent can take. Every action is checked here, whatever the model asks for.
 */
class AgentToolbox
{
    /** Built-in tool names, plus words some models send instead of a tool. A website tool never takes one. */
    private const RESERVED_TOOLS = [
        'search_knowledge', 'check_availability', 'create_booking', 'list_my_bookings', 'reschedule_booking',
        'cancel_booking', 'save_customer_details', 'handover_to_staff', 'none', 'null', 'reply', 'tool_call', 'json',
    ];

    public function __construct(
        private BuiltinClinicSchedulerConnector $scheduler,
        private ApprovalService $approvalService,
        private KnowledgeRetriever $knowledgeRetriever,
        private WebsiteActionGate $websiteActions,
        private McpToolRunner $websiteToolRunner,
        private WorkspaceNotificationService $notifications,
    ) {}

    /**
     * Website (MCP) tools the business allowed this agent to use, keyed by the name the model sees.
     *
     * @return Collection<string, AgentTool>
     */
    public function websiteTools(InstalledAgent $agent): Collection
    {
        return $this->websiteActions->enabledTools($agent, self::RESERVED_TOOLS);
    }

    /**
     * Run one tool for the customer on this conversation and log it as a task step.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function run(
        string $name,
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
        bool $allowBooking,
        bool $allowFaq,
        ?int $conversationId = null,
    ): ToolOutcome {
        $bookingTools = ['check_availability', 'create_booking', 'list_my_bookings', 'reschedule_booking', 'cancel_booking'];

        if (in_array($name, $bookingTools, true) && ! $allowBooking) {
            $this->log($taskRun, $name, false, $arguments, ['error' => 'Booking action disabled by workspace permissions.']);
            $reply = 'I can share information but cannot make bookings here. Please ask to speak with our team and they will help you book.';

            return new ToolOutcome($reply, $reply, final: true);
        }

        return match ($name) {
            'search_knowledge' => $this->searchKnowledge($arguments, $agent, $taskRun, $allowFaq),
            'check_availability' => $this->checkAvailability($arguments, $agent, $taskRun),
            'create_booking' => $this->createBooking($arguments, $agent, $taskRun, $contactPhone, $conversationId),
            'list_my_bookings' => $this->listBookings($agent, $taskRun, $contactPhone),
            'reschedule_booking' => $this->rescheduleBooking($arguments, $agent, $taskRun, $contactPhone, $conversationId),
            'cancel_booking' => $this->cancelBooking($arguments, $agent, $taskRun, $contactPhone),
            'save_customer_details' => $this->saveCustomerDetails($arguments, $taskRun, $conversationId),
            'handover_to_staff' => $this->handover($arguments, $taskRun),
            default => $this->websiteTool($name, $arguments, $agent, $taskRun, $contactPhone, $allowBooking),
        };
    }

    /**
     * Use a website tool the business switched on. Reading runs now; a change waits for the customer's YES.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function websiteTool(
        string $name,
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
        bool $allowBooking,
    ): ToolOutcome {
        $tool = $this->websiteTools($agent)->get($name);

        if (! $tool instanceof AgentTool) {
            return $this->unknownTool($name, $arguments, $taskRun);
        }

        if ($tool->kind === ToolKind::Booking && ! $allowBooking) {
            $this->log($taskRun, $tool->name, false, $arguments, ['error' => 'Booking action disabled by workspace permissions.']);
            $reply = 'I can share information but cannot make bookings here. Please ask to speak with our team and they will help you book.';

            return new ToolOutcome($reply, $reply, final: true);
        }

        ['arguments' => $arguments, 'missing' => $missing] = $this->websiteToolRunner->prepareArguments($tool, $arguments, $contactPhone);

        if ($missing !== []) {
            return new ToolOutcome('Missing required input: '.implode(', ', $missing).'. Ask the customer for it. Do not guess.');
        }

        if (! $tool->kind->needsConfirmation()) {
            try {
                return new ToolOutcome($this->websiteActions->read($agent, $taskRun, $tool, $arguments)['text']);
            } catch (McpException $exception) {
                $this->log($taskRun, $tool->name, false, $arguments, ['error' => $exception->getMessage()]);

                return new ToolOutcome($exception->getMessage(), handoverReason: "Website tool {$tool->name} failed: {$exception->getMessage()}");
            }
        }

        $calendar = $this->websiteToolRunner->calendarState($tool, $arguments, $agent->business);

        if ($calendar !== McpToolRunner::CALENDAR_FREE) {
            $this->log($taskRun, 'calendar_check', false, $arguments, ['state' => $calendar]);

            return $calendar === McpToolRunner::CALENDAR_BUSY
                ? new ToolOutcome('The business calendar shows that time as busy, so it was not booked. Ask the customer for a different time.')
                : new ToolOutcome('Calendar unavailable.', handoverReason: 'The booking time could not be checked against the calendar.');
        }

        $question = $this->websiteActions->holdForConfirmation($taskRun, $tool, $arguments);

        return new ToolOutcome($question, $question, final: true);
    }

    /**
     * Tell the model the tool does not exist so it can choose a real one.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function unknownTool(string $name, array $arguments, AgentTaskRun $taskRun): ToolOutcome
    {
        $this->log($taskRun, Str::limit($name, 60, ''), false, $arguments, ['error' => 'Unknown tool.']);

        return new ToolOutcome(
            'There is no tool with that name. Use only the listed tools, or reply to the customer with "tool_call": null.',
        );
    }

    /**
     * Upcoming, active bookings made under the customer's own WhatsApp number.
     *
     * @return Collection<int, Appointment>
     */
    public function upcomingBookings(InstalledAgent $agent, string $contactPhone): Collection
    {
        $digits = preg_replace('/\D/', '', $contactPhone) ?? '';

        if ($digits === '' || $agent->business === null) {
            return collect();
        }

        return Appointment::query()
            ->where('business_id', $agent->business_id)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereDate('scheduled_date', '>=', now($agent->business->timezone ?: 'UTC')->toDateString())
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->get()
            ->filter(fn (Appointment $appointment): bool => (preg_replace('/\D/', '', (string) $appointment->patient_phone) ?? '') === $digits)
            ->values();
    }

    public function describeBooking(Appointment $appointment): string
    {
        return "{$appointment->reference_code}: {$appointment->service_name} on {$appointment->scheduled_date?->format('Y-m-d')} at {$appointment->scheduled_time} ({$appointment->status->label()})";
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function searchKnowledge(array $arguments, InstalledAgent $agent, AgentTaskRun $taskRun, bool $allowFaq): ToolOutcome
    {
        $query = trim((string) ($arguments['query'] ?? ''));
        $found = $allowFaq && $query !== '' ? $this->knowledgeRetriever->approvedForAgent($agent, $query) : collect();

        $this->log($taskRun, 'search_knowledge', true, ['query' => $query], ['found' => $found->pluck('title')->all()]);

        return new ToolOutcome(
            $found->isEmpty()
                ? 'No approved information matches that search.'
                : $found->map(fn (array $item): string => "[{$item['type']}] {$item['title']}: {$item['content']}")->implode("\n"),
            knowledge: $found->all(),
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function checkAvailability(array $arguments, InstalledAgent $agent, AgentTaskRun $taskRun): ToolOutcome
    {
        $date = (string) ($arguments['scheduled_date'] ?? now()->addDay()->toDateString());
        $result = $this->scheduler->checkAvailability($agent->business, $date);

        $this->log($taskRun, 'check_availability', $result->succeeded, ['scheduled_date' => $date], $result->data);

        if (($result->data['needs_staff'] ?? false) === true) {
            return new ToolOutcome($result->message, needsStaffToConfirm: true);
        }

        $collected = $taskRun->collected_data ?? [];
        $checked = is_array($collected['checked_availability'] ?? null) ? $collected['checked_availability'] : [];
        $checked[$date] = $result->data['available_slots'] ?? [];
        $collected['checked_availability'] = $checked;
        $taskRun->update(['collected_data' => $collected]);

        return new ToolOutcome($result->message, $result->message);
    }

    /**
     * Book, and report only what the scheduler verified.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function createBooking(
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
        ?int $conversationId,
    ): ToolOutcome {
        $arguments = $this->bindBookingToContactPhone($arguments, $contactPhone);
        $result = $this->scheduler->createBooking($agent->business, $agent, $arguments);

        $this->log($taskRun, 'create_booking', $result->succeeded, $arguments, array_merge($result->data, ['message' => $result->message]));

        if (($result->data['needs_staff'] ?? false) === true) {
            return new ToolOutcome($result->message, needsStaffToConfirm: true);
        }

        if (! $result->succeeded) {
            $failedData = array_merge($taskRun->collected_data ?? [], $arguments, ['booking_in_progress' => true]);
            unset($failedData['scheduled_time']);
            $taskRun->update(['collected_data' => $failedData]);

            return new ToolOutcome($result->message, $result->message, final: true, status: TaskRunStatus::InProgress);
        }

        return $this->completed($result, $arguments, $agent, $taskRun, $conversationId);
    }

    private function listBookings(InstalledAgent $agent, AgentTaskRun $taskRun, string $contactPhone): ToolOutcome
    {
        $bookings = $this->upcomingBookings($agent, $contactPhone);
        $message = $bookings->isEmpty()
            ? 'You have no upcoming bookings under this number.'
            : 'Your upcoming bookings: '.$bookings->map(fn (Appointment $appointment): string => $this->describeBooking($appointment))->implode('; ').'.';

        $this->log($taskRun, 'list_my_bookings', true, [], ['references' => $bookings->pluck('reference_code')->all()]);

        return new ToolOutcome($message, $message);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function rescheduleBooking(
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
        ?int $conversationId,
    ): ToolOutcome {
        $appointment = $this->findOwnBooking($arguments, $agent, $contactPhone);

        if (! $appointment instanceof Appointment) {
            return $this->bookingNotFound($arguments, $agent, $taskRun, $contactPhone, 'reschedule_booking');
        }

        $result = $this->scheduler->rescheduleBooking(
            $agent->business,
            $agent,
            $appointment,
            (string) ($arguments['scheduled_date'] ?? ''),
            (string) ($arguments['scheduled_time'] ?? ''),
        );

        $this->log($taskRun, 'reschedule_booking', $result->succeeded, $arguments, array_merge($result->data, ['message' => $result->message]));

        if (($result->data['needs_staff'] ?? false) === true) {
            return new ToolOutcome($result->message, needsStaffToConfirm: true);
        }

        if (! $result->succeeded) {
            return new ToolOutcome($result->message, $result->message, final: true);
        }

        return $this->completed($result, $arguments, $agent, $taskRun, $conversationId);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function cancelBooking(
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
    ): ToolOutcome {
        $appointment = $this->findOwnBooking($arguments, $agent, $contactPhone);

        if (! $appointment instanceof Appointment) {
            return $this->bookingNotFound($arguments, $agent, $taskRun, $contactPhone, 'cancel_booking');
        }

        $result = $this->scheduler->cancelBooking($agent->business, $appointment);

        $this->log($taskRun, 'cancel_booking', true, $arguments, array_merge($result->data, ['message' => $result->message]));
        $taskRun->update([
            'status' => TaskRunStatus::Completed,
            'verified_external_ref' => $result->externalRef,
            'outcome_summary' => $result->message,
        ]);

        return new ToolOutcome($result->message, $result->message, final: true, status: TaskRunStatus::Completed, externalRef: $result->externalRef);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function saveCustomerDetails(array $arguments, AgentTaskRun $taskRun, ?int $conversationId): ToolOutcome
    {
        $details = collect($arguments)
            ->filter(fn (mixed $value): bool => is_scalar($value) && trim((string) $value) !== '')
            ->map(fn (mixed $value): string => Str::limit(trim(strip_tags((string) $value)), 300, ''))
            ->take(10);

        if ($details->isEmpty()) {
            return new ToolOutcome('Nothing was provided to save.');
        }

        $summary = $details->map(fn (string $value, string|int $key): string => Str::headline((string) $key).": {$value}")->implode('; ');
        $taskRun->update(['collected_data' => array_merge($taskRun->collected_data ?? [], ['customer_details' => $details->all()])]);

        if ($conversationId !== null) {
            ConversationNote::query()->create([
                'conversation_id' => $conversationId,
                'user_id' => null,
                'body' => "Customer details: {$summary}",
            ]);
        }

        $this->log($taskRun, 'save_customer_details', true, $details->all(), []);

        return new ToolOutcome('The details were saved for the team.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function handover(array $arguments, AgentTaskRun $taskRun): ToolOutcome
    {
        $reason = Str::limit(trim((string) ($arguments['reason'] ?? '')), 300, '') ?: 'The agent asked for staff help.';
        $this->log($taskRun, 'handover_to_staff', true, ['reason' => $reason], []);

        return new ToolOutcome($reason, handoverReason: $reason);
    }

    /**
     * Record a verified booking change and ask staff to approve it when the workspace requires that.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function completed(
        ActionResult $result,
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        ?int $conversationId,
    ): ToolOutcome {
        $requiresApproval = (bool) data_get($agent->config, 'permitted_actions.require_staff_approval_for_confirmations', true);
        $status = $requiresApproval ? TaskRunStatus::PendingApproval : TaskRunStatus::Completed;

        $taskRun->update([
            'status' => $status,
            'collected_data' => $arguments,
            'verified_external_ref' => $result->externalRef,
            'outcome_summary' => $result->message,
        ]);

        if (isset($result->data['appointment_id'])) {
            $appointment = Appointment::query()->find($result->data['appointment_id']);

            if ($appointment instanceof Appointment) {
                if ($requiresApproval) {
                    $this->approvalService->createForAppointment($agent, $taskRun, $appointment, $conversationId);
                } elseif ($agent->business !== null) {
                    $date = $appointment->scheduled_date?->format('Y-m-d') ?? '';
                    $this->notifications->notifyInboxOperators(
                        business: $agent->business,
                        category: 'appointment_booked',
                        title: "New WhatsApp booking: {$appointment->patient_name}",
                        body: "{$appointment->service_name} on {$date} at {$appointment->scheduled_time} ({$appointment->reference_code})",
                        url: route('appointments.index'),
                        severity: 'info',
                    );
                }
            }
        }

        return new ToolOutcome($result->message, $result->message, final: true, status: $status, externalRef: $result->externalRef);
    }

    /**
     * A booking is found only among the customer's own. Without a reference, it must be their only one.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function findOwnBooking(array $arguments, InstalledAgent $agent, string $contactPhone): ?Appointment
    {
        $bookings = $this->upcomingBookings($agent, $contactPhone);
        $reference = Str::upper(trim((string) ($arguments['reference_code'] ?? '')));

        if ($reference === '') {
            return $bookings->count() === 1 ? $bookings->first() : null;
        }

        return $bookings->first(fn (Appointment $appointment): bool => Str::upper($appointment->reference_code) === $reference);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function bookingNotFound(array $arguments, InstalledAgent $agent, AgentTaskRun $taskRun, string $contactPhone, string $tool): ToolOutcome
    {
        $this->log($taskRun, $tool, false, $arguments, ['error' => 'No matching booking for this customer.']);

        $bookings = $this->upcomingBookings($agent, $contactPhone);
        $message = $bookings->isEmpty()
            ? 'I could not find an upcoming booking under this number.'
            : 'Which booking do you mean? '.$bookings->map(fn (Appointment $appointment): string => $this->describeBooking($appointment))->implode('; ').'.';

        return new ToolOutcome($message, $message, final: true);
    }

    /**
     * Always book under the WhatsApp number the customer is chatting from.
     *
     * The model's phone argument comes from what the customer typed, so it could name someone else's number.
     * A different number is kept only as a note for staff, never as the booking's contact number.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function bindBookingToContactPhone(array $arguments, string $contactPhone): array
    {
        $requestedPhone = trim((string) ($arguments['patient_phone'] ?? ''));
        $requestedDigits = preg_replace('/\D/', '', $requestedPhone) ?? '';
        $contactDigits = preg_replace('/\D/', '', $contactPhone) ?? '';

        if ($requestedDigits !== '' && $requestedDigits !== $contactDigits) {
            $existingNotes = trim((string) ($arguments['notes'] ?? ''));
            $arguments['notes'] = trim($existingNotes."\nCustomer mentioned another contact number: {$requestedPhone}");
        }

        $arguments['patient_phone'] = $contactPhone;

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $confirmation
     */
    private function log(AgentTaskRun $taskRun, string $step, bool $succeeded, array $request, array $confirmation): void
    {
        AgentTaskStep::query()->create([
            'task_run_id' => $taskRun->getKey(),
            'step_key' => $step,
            'status' => $succeeded ? 'completed' : 'failed',
            'request_payload' => $request,
            'confirmation_payload' => $confirmation,
        ]);
    }
}
