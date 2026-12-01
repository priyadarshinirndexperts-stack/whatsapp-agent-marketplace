<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Listeners\HandleWhatsAppMessageStatusUpdated;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\Message;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Events\WhatsAppMessageStatusUpdated;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Inbox\TeamInbox;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TeamInboxHandoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_human_takeover_pauses_ai_until_returned_and_syncs_delivery_status(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::sequence()
                ->push(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.ai.1']]], 200)
                ->push(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.human.1']]], 200),
        ]);

        $staff = User::factory()->create(['name' => 'Clinic Receptionist']);
        $business = Business::factory()->create();
        $business->users()->attach($staff->id, ['role' => BusinessRole::Operator->value]);

        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);

        // 1. Initial inbound WhatsApp message triggers AI reply and creates Inbox thread
        app(HandleWhatsAppMessageReceived::class)->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15557778888',
                'id' => 'wamid.in.1',
                'type' => 'text',
                'text' => ['body' => 'Hello clinic!'],
            ],
            contact: ['wa_id' => '15557778888', 'profile' => ['name' => 'Meera']],
        ));

        $conversation = Conversation::query()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame(ConversationHandlingMode::Ai, $conversation->handling_mode);
        $this->assertSame(2, $conversation->messages()->count());

        // 2. Staff opens Team Inbox, takes over, adds note + tag, and sends manual reply
        $this->actingAs($staff);

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('takeOver')
            ->assertSee('AI replies are now paused')
            ->set('noteBody', 'Patient prefers evening slots.')
            ->call('addNote')
            ->set('newTag', 'VIP')
            ->call('addTag')
            ->set('replyBody', 'Hi Meera, Sarah from front desk here. How can I help?')
            ->call('sendReply')
            ->assertSee('Reply sent.');

        $conversation->refresh();
        $this->assertSame(ConversationHandlingMode::Human, $conversation->handling_mode);
        $this->assertSame(['VIP'], $conversation->tags);
        $this->assertDatabaseHas('conversation_notes', [
            'conversation_id' => $conversation->id,
            'body' => 'Patient prefers evening slots.',
        ]);

        // 3. Another inbound customer message arrives while Human is handling -> AI MUST stay silent
        app(HandleWhatsAppMessageReceived::class)->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15557778888',
                'id' => 'wamid.in.2',
                'type' => 'text',
                'text' => ['body' => 'Thanks Sarah!'],
            ],
        ));

        // Only 1 new inbound message added (total 4: in1, ai1, human1, in2); no new AI reply sent
        $this->assertSame(4, $conversation->messages()->count());
        $this->assertSame(MessageSenderType::Contact, $conversation->messages()->latest('id')->first()->sender_type);

        // 4. Meta delivery status webhook updates stored human message
        app(HandleWhatsAppMessageStatusUpdated::class)->handle(new WhatsAppMessageStatusUpdated(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            status: ['id' => 'wamid.human.1', 'status' => 'read'],
        ));

        $this->assertSame('read', Message::query()->where('wamid', 'wamid.human.1')->value('delivery_status'));

        // 5. Staff returns conversation to AI and toggles resolved
        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('returnToAi')
            ->call('toggleResolved');

        $conversation->refresh();
        $this->assertSame(ConversationHandlingMode::Ai, $conversation->handling_mode);
        $this->assertSame(ConversationStatus::Resolved, $conversation->status);
    }

    public function test_team_inbox_isolates_conversations_by_business(): void
    {
        $staff = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($staff->id, ['role' => BusinessRole::Operator->value]);

        $otherBusiness = Business::factory()->create();
        $otherConversation = Conversation::factory()->create([
            'business_id' => $otherBusiness->id,
            'last_message_preview' => 'Secret other clinic chat',
        ]);

        $this->actingAs($staff);

        Livewire::test(TeamInbox::class)
            ->assertDontSee('Secret other clinic chat')
            ->call('selectConversation', $otherConversation->id)
            ->assertNotFound();
    }
}
