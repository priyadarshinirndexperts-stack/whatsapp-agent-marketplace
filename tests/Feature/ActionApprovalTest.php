<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Services\ApprovalService;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Inbox\TeamInbox;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ActionApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_booking_creates_approval_and_staff_can_approve_or_reject(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.confirm.1']],
            ], 200),
        ]);

        $staff = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($staff->id, ['role' => BusinessRole::Operator->value]);

        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $conversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'whatsapp_account_id' => $account->id,
            'installed_agent_id' => $agent->id,
        ]);

        $tomorrow = now()->addDay()->toDateString();
        $approvals = app(ApprovalService::class);

        $firstRun = AgentTaskRun::query()->create([
            'business_id' => $business->id,
            'installed_agent_id' => $agent->id,
            'session_id' => "conv:{$conversation->id}",
            'task_key' => 'assistant_turn',
            'status' => TaskRunStatus::PendingApproval,
            'collected_data' => [],
        ]);
        $appointment = Appointment::query()->create([
            'business_id' => $business->id,
            'installed_agent_id' => $agent->id,
            'reference_code' => 'APT-APP01',
            'patient_name' => 'Riya Sharma',
            'patient_phone' => '+15551112222',
            'service_name' => 'Dental Checkup',
            'scheduled_date' => $tomorrow,
            'scheduled_time' => '10:30',
            'status' => AppointmentStatus::PendingApproval,
        ]);
        $approval = $approvals->createForAppointment($agent, $firstRun, $appointment, $conversation->id);

        $this->assertSame(ApprovalStatus::Pending, $approval->status);
        $this->assertSame(AppointmentStatus::PendingApproval, $appointment->status);

        $this->actingAs($staff);

        Livewire::test(TeamInbox::class)
            ->assertSee($appointment->reference_code)
            ->call('approveAction', $approval->id)
            ->assertSee('Action approved and confirmed.');

        $this->assertSame(ApprovalStatus::Approved, $approval->fresh()->status);
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
        $this->assertSame(TaskRunStatus::Completed, $firstRun->fresh()->status);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'wamid' => 'wamid.confirm.1',
        ]);

        // Test rejecting a second pending approval cancels its appointment
        $secondRun = AgentTaskRun::query()->create([
            'business_id' => $business->id,
            'installed_agent_id' => $agent->id,
            'session_id' => 'conv:reject-test',
            'task_key' => 'assistant_turn',
            'status' => TaskRunStatus::PendingApproval,
            'collected_data' => [],
        ]);
        $secondAppointment = Appointment::query()->create([
            'business_id' => $business->id,
            'installed_agent_id' => $agent->id,
            'reference_code' => 'APT-REJ02',
            'patient_name' => 'Aman Verma',
            'patient_phone' => '+15553334444',
            'service_name' => 'Dental Checkup',
            'scheduled_date' => $tomorrow,
            'scheduled_time' => '11:30',
            'status' => AppointmentStatus::PendingApproval,
        ]);
        $secondApproval = $approvals->createForAppointment($agent, $secondRun, $secondAppointment, $conversation->id);

        Livewire::test(TeamInbox::class)
            ->call('rejectAction', $secondApproval->id)
            ->assertSee('Action rejected.');

        $this->assertSame(ApprovalStatus::Rejected, $secondApproval->fresh()->status);
        $this->assertSame(AppointmentStatus::Cancelled, $secondAppointment->fresh()->status);
    }
}
