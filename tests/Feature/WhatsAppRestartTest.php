<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\Message;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Models\Business;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppRestartTest extends TestCase
{
    use RefreshDatabase;

    public function test_typing_restart_resolves_previous_chat_and_starts_a_fresh_ai_conversation(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => fn() => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.out.' . Str::uuid()]],
            ], 200),
        ]);

        $business = Business::factory()->create(['name' => 'Sunrise Dental']);
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);
        $listener = app(HandleWhatsAppMessageReceived::class);

        // 1. Start a booking flow so a conversation, messages, and an in-progress task run exist.
        $listener->handle($this->inboundEvent($webhookEvent, $account, '15551112222', 'wamid.in.1', 'I want to book an appointment'));

        $oldConversation = Conversation::query()->sole();
        $oldTaskRun = AgentTaskRun::query()->where('session_id', "conv:{$oldConversation->id}")->sole();
        $this->assertSame(TaskRunStatus::InProgress, $oldTaskRun->status);
        $this->assertTrue((bool) data_get($oldTaskRun->collected_data, 'booking_in_progress'));

        // 2. Customer types "Restart" (case-insensitive) -> old chat resolved, new AI chat opened.
        $listener->handle($this->inboundEvent($webhookEvent, $account, '15551112222', 'wamid.in.2', '  Restart  '));

        $oldConversation->refresh();
        $oldTaskRun->refresh();
        $this->assertSame(ConversationStatus::Resolved, $oldConversation->status);
        $this->assertSame(TaskRunStatus::Failed, $oldTaskRun->status);
        $this->assertSame('Conversation restarted by customer.', $oldTaskRun->outcome_summary);

        $newConversation = Conversation::query()
            ->where('id', '!=', $oldConversation->id)
            ->sole();

        $this->assertSame(ConversationStatus::Open, $newConversation->status);
        $this->assertSame(ConversationHandlingMode::Ai, $newConversation->handling_mode);
        $this->assertSame($agent->id, $newConversation->installed_agent_id);

        $welcomeMessage = $newConversation->messages()->sole();
        $this->assertSame(MessageSenderType::Ai, $welcomeMessage->sender_type);
        $this->assertStringContainsString('Conversation restarted.', $welcomeMessage->body);
        $this->assertStringContainsString('Sunrise Dental', $welcomeMessage->body);

        // 3. Follow-up message runs on the new conversation without carrying over old booking state.
        $listener->handle($this->inboundEvent($webhookEvent, $account, '15551112222', 'wamid.in.3', 'Hello'));

        $newTaskRun = AgentTaskRun::query()->where('session_id', "conv:{$newConversation->id}")->sole();
        $this->assertSame([], $newTaskRun->collected_data);
        $this->assertSame(3, $newConversation->messages()->count());
        $this->assertStringNotContainsString(
            'provide:',
            (string) $newConversation->messages()->latest('id')->value('body'),
        );
    }

    public function test_restart_clears_remembered_lead_and_agent_memory_and_recovers_from_human_handover(): void
    {
        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => fn() => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.out.' . Str::uuid()]],
            ], 200),
            'https://llm.example/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'reply_text' => 'Hi! Are you looking to buy or rent?',
                                'intent' => 'general',
                                'tool_call' => null,
                                'should_escalate' => false,
                                'escalation_reason' => null,
                                'lead_details' => [],
                            ]),
                        ],
                    ]
                ],
            ], 200),
        ]);

        $business = Business::factory()->create(['name' => 'Skyline Realty', 'industry' => 'Real Estate']);
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'property-lead-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $contact = Contact::factory()->create([
            'business_id' => $business->id,
            'wa_id' => '15553334444',
            'phone' => '+15553334444',
            'metadata' => [
                'crm_stage' => 'hot',
                'lead' => [
                    'details' => ['intent' => 'buy', 'area' => 'Indiranagar', 'budget' => '2 Cr'],
                    'temperature' => 'hot',
                ],
                'agent_memory' => [
                    $agent->id => ['Prefers 3 BHK apartments'],
                ],
            ],
        ]);

        $escalatedConversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'whatsapp_account_id' => $account->id,
            'installed_agent_id' => $agent->id,
            'contact_id' => $contact->id,
            'handling_mode' => ConversationHandlingMode::Human,
            'status' => ConversationStatus::Pending,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);
        $listener = app(HandleWhatsAppMessageReceived::class);

        $listener->handle($this->inboundEvent($webhookEvent, $account, '15553334444', 'wamid.in.restart', '/restart'));

        $contact->refresh();
        $escalatedConversation->refresh();

        $this->assertSame(ConversationStatus::Resolved, $escalatedConversation->status);
        $this->assertNull($contact->leadTemperature());
        $this->assertSame([], $contact->leadDetails());
        $this->assertSame('new', $contact->metadata['crm_stage'] ?? null);
        $this->assertArrayNotHasKey('agent_memory', $contact->metadata ?? []);

        $freshConversation = Conversation::query()
            ->where('id', '!=', $escalatedConversation->id)
            ->sole();

        $this->assertSame(ConversationHandlingMode::Ai, $freshConversation->handling_mode);
        $this->assertSame(ConversationStatus::Open, $freshConversation->status);

        // Next message goes to the LLM with empty lead details and no old messages.
        $listener->handle($this->inboundEvent($webhookEvent, $account, '15553334444', 'wamid.in.next', 'Hi there'));

        Http::assertSent(function (Request $request): bool {
            if (!str_contains($request->url(), 'llm.example')) {
                return false;
            }

            $system = $request['messages'][0]['content'];
            $historyContents = collect($request['messages'])->pluck('content')->implode("\n");

            return str_contains($system, 'Known so far: {}')
                && !str_contains($historyContents, 'Indiranagar');
        });
    }

    public function test_restart_does_not_bypass_opt_out(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake();

        $business = Business::factory()->create();
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        Contact::factory()->create([
            'business_id' => $business->id,
            'wa_id' => '15558889999',
            'phone' => '+15558889999',
            'opt_in_status' => 'opted_out',
            'opted_out_at' => now(),
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);

        app(HandleWhatsAppMessageReceived::class)->handle(
            $this->inboundEvent($webhookEvent, $account, '15558889999', 'wamid.in.optedout', 'restart'),
        );

        Http::assertNothingSent();
        $this->assertSame(1, Message::query()->count());
    }

    private function inboundEvent(
        WhatsAppWebhookEvent $webhookEvent,
        WhatsAppAccount $account,
        string $from,
        string $wamid,
        string $body,
    ): WhatsAppMessageReceived {
        return new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => $from,
                'id' => $wamid,
                'type' => 'text',
                'text' => ['body' => $body],
            ],
            contact: ['wa_id' => $from, 'profile' => ['name' => 'Test User']],
        );
    }
}
