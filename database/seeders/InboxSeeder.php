<?php

namespace Database\Seeders;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageDirection;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Inbox\Models\EscalationEvent;
use App\Domains\Inbox\Models\Message;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;

class InboxSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $clinic = Business::query()->firstWhere('slug', 'demo-clinic');

        if (! $clinic instanceof Business || $clinic->conversations()->exists()) {
            return;
        }

        $staff = User::query()->firstWhere('email', 'staff@example.com')
            ?? User::query()->firstWhere('email', 'test@example.com');
        $agent = InstalledAgent::query()->where('business_id', $clinic->getKey())->first();

        // Conversation 1: Escalated booking waiting for staff approval
        $patientOne = Contact::query()->firstOrCreate(
            ['business_id' => $clinic->getKey(), 'wa_id' => '15552345678'],
            [
                'phone' => '+15552345678',
                'name' => 'Riya Sharma',
                'last_inbound_at' => now()->subMinutes(12),
            ]
        );

        $convOne = Conversation::query()->create([
            'business_id' => $clinic->getKey(),
            'installed_agent_id' => $agent?->getKey(),
            'contact_id' => $patientOne->getKey(),
            'handling_mode' => ConversationHandlingMode::Human,
            'assigned_user_id' => $staff?->getKey(),
            'status' => ConversationStatus::Pending,
            'tags' => ['Dental', 'Needs Confirmation'],
            'last_message_at' => now()->subMinutes(10),
            'last_message_preview' => 'Appointment request APT-DEMO01 recorded (pending confirmation).',
        ]);

        Message::query()->create([
            'conversation_id' => $convOne->getKey(),
            'direction' => MessageDirection::Inbound,
            'sender_type' => MessageSenderType::Contact,
            'body' => 'Hi, can I book a dental checkup tomorrow at 10:30 AM?',
            'delivery_status' => 'received',
        ]);

        Message::query()->create([
            'conversation_id' => $convOne->getKey(),
            'direction' => MessageDirection::Outbound,
            'sender_type' => MessageSenderType::Ai,
            'body' => 'Appointment request APT-DEMO01 recorded for tomorrow at 10:30 (pending clinic staff confirmation).',
            'delivery_status' => 'delivered',
        ]);

        EscalationEvent::query()->create([
            'conversation_id' => $convOne->getKey(),
            'triggered_by' => 'ai',
            'from_mode' => ConversationHandlingMode::Ai->value,
            'to_mode' => ConversationHandlingMode::Human->value,
            'reason' => 'Patient appointment request requires front-desk confirmation.',
        ]);

        if ($staff instanceof User) {
            ConversationNote::query()->create([
                'conversation_id' => $convOne->getKey(),
                'user_id' => $staff->getKey(),
                'body' => 'Dr. Nair is available at 10:30 AM — ready to confirm.',
            ]);
        }

        $appointment = Appointment::query()->firstOrCreate(
            ['reference_code' => 'APT-DEMO01'],
            [
                'business_id' => $clinic->getKey(),
                'installed_agent_id' => $agent?->getKey(),
                'patient_name' => 'Riya Sharma',
                'patient_phone' => '+15552345678',
                'service_name' => 'Dental Checkup & Cleaning',
                'scheduled_date' => now()->addDay()->toDateString(),
                'scheduled_time' => '10:30',
                'status' => AppointmentStatus::PendingApproval,
            ]
        );

        $taskRun = $agent instanceof InstalledAgent
            ? AgentTaskRun::query()->create([
                'business_id' => $clinic->getKey(),
                'installed_agent_id' => $agent->getKey(),
                'session_id' => "conv:{$convOne->getKey()}",
                'contact_phone' => $patientOne->phone,
                'task_key' => 'clinic-appointment-agent',
                'status' => TaskRunStatus::PendingApproval,
                'verified_external_ref' => 'APT-DEMO01',
                'outcome_summary' => 'Pending staff confirmation.',
            ])
            : null;

        ActionApproval::query()->create([
            'business_id' => $clinic->getKey(),
            'conversation_id' => $convOne->getKey(),
            'installed_agent_id' => $agent?->getKey(),
            'task_run_id' => $taskRun?->getKey(),
            'appointment_id' => $appointment->getKey(),
            'action_type' => 'confirm_appointment',
            'summary' => "Confirm Dental Checkup & Cleaning for Riya Sharma at 10:30 ({$appointment->reference_code})",
            'payload' => [
                'reference_code' => $appointment->reference_code,
                'patient_name' => 'Riya Sharma',
                'patient_phone' => '+15552345678',
                'scheduled_time' => '10:30',
            ],
            'status' => ApprovalStatus::Pending,
        ]);

        // Conversation 2: AI actively answering FAQ
        $patientTwo = Contact::query()->firstOrCreate(
            ['business_id' => $clinic->getKey(), 'wa_id' => '15558765432'],
            [
                'phone' => '+15558765432',
                'name' => 'Arjun Patel',
                'last_inbound_at' => now()->subMinutes(4),
            ]
        );

        $convTwo = Conversation::query()->create([
            'business_id' => $clinic->getKey(),
            'installed_agent_id' => $agent?->getKey(),
            'contact_id' => $patientTwo->getKey(),
            'handling_mode' => ConversationHandlingMode::Ai,
            'status' => ConversationStatus::Open,
            'tags' => ['Insurance FAQ'],
            'last_message_at' => now()->subMinutes(3),
            'last_message_preview' => 'Yes, cashless outpatient coverage is supported for Star Health.',
        ]);

        Message::query()->create([
            'conversation_id' => $convTwo->getKey(),
            'direction' => MessageDirection::Inbound,
            'sender_type' => MessageSenderType::Contact,
            'body' => 'Do you accept Star Health insurance and have parking?',
            'delivery_status' => 'received',
        ]);

        Message::query()->create([
            'conversation_id' => $convTwo->getKey(),
            'direction' => MessageDirection::Outbound,
            'sender_type' => MessageSenderType::Ai,
            'body' => 'Free patient parking is available behind Building B, and cashless outpatient coverage is supported for Star Health with a valid policy card.',
            'delivery_status' => 'read',
        ]);
    }
}
