<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Inbox\Models\Conversation;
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

        $turn = app(AgentOrchestrator::class)->handleTurn(
            agent: $agent,
            sessionId: "conv:{$conversation->id}",
            userMessage: "Book Dental Checkup on {$tomorrow} at 10:30 AM, my name is Riya Sharma",
            history: [],
            contactPhone: '+15551112222',
            conversationId: $conversation->id,
        );

        $approval = ActionApproval::query()->where('business_id', $business->id)->firstOrFail();
        $appointment = Appointment::query()->where('reference_code', $turn->verifiedExternalRef)->firstOrFail();
        $taskRun = AgentTaskRun::query()->findOrFail($turn->taskRunId);

        $this->assertSame(ApprovalStatus::Pending, $approval->status);
        $this->assertSame(AppointmentStatus::PendingApproval, $appointment->status);

        $this->actingAs($staff);

        Livewire::test(TeamInbox::class)
            ->assertSee($appointment->reference_code)
            ->call('approveAction', $approval->id)
            ->assertSee('Action approved and confirmed.');

        $this->assertSame(ApprovalStatus::Approved, $approval->fresh()->status);
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
        $this->assertSame(TaskRunStatus::Completed, $taskRun->fresh()->status);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'wamid' => 'wamid.confirm.1',
        ]);

        // Test rejecting a second pending approval cancels its appointment
        $secondTurn = app(AgentOrchestrator::class)->handleTurn(
            agent: $agent,
            sessionId: 'conv:reject-test',
            userMessage: "Book Dental Checkup on {$tomorrow} at 11:30 AM, my name is Aman Verma",
            history: [],
            contactPhone: '+15553334444',
            conversationId: $conversation->id,
        );

        $secondApproval = ActionApproval::query()
            ->where('status', ApprovalStatus::Pending->value)
            ->firstOrFail();

        Livewire::test(TeamInbox::class)
            ->call('rejectAction', $secondApproval->id)
            ->assertSee('Action rejected.');

        $this->assertSame(ApprovalStatus::Rejected, $secondApproval->fresh()->status);
        $this->assertSame(
            AppointmentStatus::Cancelled,
            Appointment::query()->where('reference_code', $secondTurn->verifiedExternalRef)->value('status')
        );
    }
}
