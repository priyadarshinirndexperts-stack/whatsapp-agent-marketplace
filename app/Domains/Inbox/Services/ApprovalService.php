<?php

namespace App\Domains\Inbox\Services;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Exceptions\ApprovalAlreadyReviewedException;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\User;
use App\Services\WorkspaceNotificationService;
use Illuminate\Support\Facades\DB;

class ApprovalService
{
    public function __construct(
        private HandoverService $handoverService,
        private WebsiteIntegrationService $websiteIntegrations,
        private WorkspaceNotificationService $notifications,
    ) {}

    /**
     * Create a pending staff approval request for an appointment coordinated by an agent.
     */
    public function createForAppointment(
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        Appointment $appointment,
        ?int $conversationId = null,
    ): ActionApproval {
        $date = $appointment->scheduled_date?->format('Y-m-d') ?? '';

        $approval = ActionApproval::query()->updateOrCreate(
            [
                'business_id' => $agent->business_id,
                'appointment_id' => $appointment->getKey(),
                'status' => ApprovalStatus::Pending->value,
            ],
            [
                'conversation_id' => $conversationId,
                'installed_agent_id' => $agent->getKey(),
                'task_run_id' => $taskRun->getKey(),
                'action_type' => 'confirm_appointment',
                'summary' => "Confirm {$appointment->service_name} for {$appointment->patient_name} on {$date} at {$appointment->scheduled_time} ({$appointment->reference_code})",
                'payload' => [
                    'reference_code' => $appointment->reference_code,
                    'patient_name' => $appointment->patient_name,
                    'patient_phone' => $appointment->patient_phone,
                    'service_name' => $appointment->service_name,
                    'scheduled_date' => $date,
                    'scheduled_time' => $appointment->scheduled_time,
                ],
            ]
        );

        $agent->loadMissing('business');

        if ($approval->wasRecentlyCreated && $agent->business !== null) {
            $this->notifications->notifyInboxOperators(
                business: $agent->business,
                category: 'approval_required',
                title: "Approval needed: {$appointment->reference_code}",
                body: $approval->summary,
                url: $conversationId !== null
                    ? route('inbox.index', ['conversation' => $conversationId])
                    : route('appointments.index'),
                severity: 'urgent',
            );
        }

        return $approval;
    }

    /**
     * Approve a pending action, confirm its linked booking, and notify the customer if linked to a conversation.
     */
    public function approve(ActionApproval $approval, User $reviewer, ?string $notes = null): void
    {
        $confirmationText = null;
        $conversation = null;
        $newlyConfirmed = false;

        DB::transaction(function () use ($approval, $reviewer, $notes, &$confirmationText, &$conversation, &$newlyConfirmed): void {
            $this->lockPendingApproval($approval);
            $approval->load(['appointment', 'taskRun', 'conversation']);

            if ($approval->appointment?->status === AppointmentStatus::Cancelled) {
                throw new ApprovalAlreadyReviewedException('This booking was cancelled, so it can no longer be approved.');
            }

            $approval->update([
                'status' => ApprovalStatus::Approved,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            if ($approval->appointment instanceof Appointment) {
                $approval->appointment->loadMissing('business');
                $newlyConfirmed = $approval->appointment->status !== AppointmentStatus::Confirmed;
                $approval->appointment->update(['status' => AppointmentStatus::Confirmed]);

                $date = $approval->appointment->scheduled_date?->format('Y-m-d') ?? '';
                $teamLabel = $approval->appointment->business?->name ?? 'our team';
                $what = $approval->appointment->business?->industry === 'Real Estate'
                    ? "site visit {$approval->appointment->reference_code} to {$approval->appointment->service_name}"
                    : "booking {$approval->appointment->reference_code} for {$approval->appointment->service_name}";
                $confirmationText = "Your {$what} on {$date} at {$approval->appointment->scheduled_time} is confirmed by {$teamLabel}.";
            }

            if ($approval->taskRun instanceof AgentTaskRun) {
                $approval->taskRun->update([
                    'status' => TaskRunStatus::Completed,
                    'outcome_summary' => $confirmationText ?? 'Approved by staff.',
                ]);
            }

            $conversation = $approval->conversation;
        });

        if ($conversation instanceof Conversation && $confirmationText !== null) {
            $this->handoverService->sendHumanReply($conversation, $reviewer, $confirmationText);
        }

        if ($newlyConfirmed && $approval->appointment instanceof Appointment && $approval->appointment->business !== null) {
            $this->websiteIntegrations->dispatchAppointmentEvent(
                $approval->appointment->business,
                'appointment.confirmed',
                $approval->appointment,
            );
            app(ExternalCalendarService::class)->pushAppointmentToGoogle(
                $approval->appointment->business,
                $approval->appointment,
            );
        }
    }

    /**
     * Reject a pending action, cancel any linked pending appointment, and record reviewer notes.
     */
    public function reject(ActionApproval $approval, User $reviewer, ?string $notes = null): void
    {
        $cancelledAppointment = null;

        DB::transaction(function () use ($approval, $reviewer, $notes, &$cancelledAppointment): void {
            $this->lockPendingApproval($approval);
            $approval->load(['appointment.business', 'taskRun', 'conversation']);

            $approval->update([
                'status' => ApprovalStatus::Rejected,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            if ($approval->appointment instanceof Appointment
                && $approval->appointment->status === AppointmentStatus::PendingApproval) {
                $approval->appointment->update(['status' => AppointmentStatus::Cancelled]);
                $cancelledAppointment = $approval->appointment;
            }

            if ($approval->taskRun instanceof AgentTaskRun) {
                $approval->taskRun->update([
                    'status' => TaskRunStatus::Failed,
                    'outcome_summary' => $notes ?? 'Rejected by staff.',
                ]);
            }

            if ($approval->conversation instanceof Conversation) {
                ConversationNote::query()->create([
                    'conversation_id' => $approval->conversation->getKey(),
                    'user_id' => $reviewer->getKey(),
                    'body' => 'Rejected approval request: '.($notes ?: $approval->summary),
                ]);
            }
        });

        if ($cancelledAppointment instanceof Appointment && $cancelledAppointment->business !== null) {
            $this->websiteIntegrations->dispatchAppointmentEvent(
                $cancelledAppointment->business,
                'appointment.cancelled',
                $cancelledAppointment,
            );
            app(ExternalCalendarService::class)->deleteAppointmentFromGoogle(
                $cancelledAppointment->business,
                $cancelledAppointment,
            );
        }
    }

    /**
     * Lock the approval row for this transaction and make sure nobody has reviewed it yet.
     *
     * The lock stops two staff members (or a double click) from approving or rejecting the same request twice.
     *
     * @throws ApprovalAlreadyReviewedException
     */
    private function lockPendingApproval(ActionApproval $approval): void
    {
        $current = ActionApproval::query()->whereKey($approval->getKey())->lockForUpdate()->first();

        if (! $current instanceof ActionApproval) {
            throw new ApprovalAlreadyReviewedException('This request no longer exists.');
        }

        if ($current->status !== ApprovalStatus::Pending) {
            throw ApprovalAlreadyReviewedException::forStatus(strtolower($current->status->name));
        }
    }
}
