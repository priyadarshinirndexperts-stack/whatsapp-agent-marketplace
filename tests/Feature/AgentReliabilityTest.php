<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\EscalationEvent;
use App\Domains\Inbox\Models\Message;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Marketplace\InstalledAgentsDashboard;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Replies that fail are handed to staff, each chat keeps its own agent, one agent answers a number, and old visits
 * are flagged. The suite clock is Monday 2026-11-30 08:00 UTC.
 */
class AgentReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    private WhatsAppAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        $this->business = Business::factory()->create(['industry' => 'Healthcare & Clinics', 'timezone' => 'UTC']);
        $this->owner = User::factory()->create();
        $this->business->users()->attach($this->owner->id, ['role' => BusinessRole::Owner->value]);
        $this->account = WhatsAppAccount::factory()->create(['business_id' => $this->business->id, 'status' => WhatsAppAccountStatus::Connected]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'llm.example')) {
                return Http::response(['choices' => [['message' => ['content' => 'Hello from the agent.']]]]);
            }

            return Http::response(['messages' => [['id' => 'wamid.out']]]);
        });
    }

    public function test_a_reply_has_a_time_limit_and_is_never_retried(): void
    {
        $listener = app(HandleWhatsAppMessageReceived::class);

        $this->assertSame(300, $listener->timeout);
        $this->assertSame(1, $listener->tries);
        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $listener->timeout);
    }

    public function test_a_failed_reply_hands_the_chat_to_staff(): void
    {
        $conversation = $this->conversation();

        app(HandleWhatsAppMessageReceived::class)->failed($this->event('Book me in'), new RuntimeException('Timed out'));

        $conversation->refresh();
        $this->assertSame(ConversationHandlingMode::Human, $conversation->handling_mode);
        $this->assertStringContainsString('could not finish its reply', EscalationEvent::query()->sole()->reason);
    }

    public function test_a_chat_keeps_its_own_agent_when_another_is_active_on_the_number(): void
    {
        $original = $this->customAgent('Original Helper');
        $newer = $this->customAgent('Newer Helper');
        $conversation = $this->conversation(['installed_agent_id' => $original->id]);

        app(HandleWhatsAppMessageReceived::class)->handle($this->event('Hello again'));

        $this->assertSame($original->id, $conversation->fresh()->installed_agent_id);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && str_contains((string) $request['messages'][0]['content'], 'You are "Original Helper"'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && str_contains((string) $request['messages'][0]['content'], 'You are "Newer Helper"'));
        $this->assertNotSame($original->id, $newer->id);
    }

    public function test_a_chat_moves_to_the_active_agent_when_its_own_was_paused(): void
    {
        $paused = $this->customAgent('Paused Helper', InstalledAgentStatus::Paused);
        $active = $this->customAgent('Live Helper');
        $conversation = $this->conversation(['installed_agent_id' => $paused->id]);

        app(HandleWhatsAppMessageReceived::class)->handle($this->event('Hello'));

        $this->assertSame($active->id, $conversation->fresh()->installed_agent_id);
    }

    public function test_only_one_agent_can_be_active_on_a_number(): void
    {
        $live = $this->customAgent('Live Helper');
        $template = AgentTemplate::factory()->create();
        $second = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $this->account->id,
            'status' => InstalledAgentStatus::Paused,
        ]);
        $this->actingAs($this->owner);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $second])
            ->call('activateAgent')
            ->assertSee("{$live->name} is already active on this WhatsApp number");

        Livewire::test(InstalledAgentsDashboard::class)
            ->call('activate', $second->id)
            ->assertSee("{$live->name} is already active on this WhatsApp number");

        $this->assertSame(InstalledAgentStatus::Paused, $second->fresh()->status);
    }

    public function test_predefined_agents_are_told_about_an_earlier_visit(): void
    {
        $agent = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
            'whatsapp_account_id' => $this->account->id,
            'status' => InstalledAgentStatus::Active,
        ]);
        $conversation = $this->conversation(['installed_agent_id' => $agent->id]);

        $this->travel(-4)->days();
        Message::factory()->create(['conversation_id' => $conversation->id, 'body' => '28/12/2026 10:30']);
        $this->travel(4)->days();
        Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'Need an appointment']);

        app(AgentOrchestrator::class)->handleTurn($agent, 'conv:1', 'Need an appointment', contactPhone: '+15551234567', conversationId: $conversation->id);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && str_contains((string) $request['messages'][0]['content'], 'The customer came back on Monday, 2026-11-30 08:00 after a break'));
    }

    public function test_website_leads_go_only_to_an_active_agent(): void
    {
        $this->customAgent('Paused Helper', InstalledAgentStatus::Paused);
        $plainKey = app(WebsiteIntegrationService::class)->generateApiKey($this->business);

        $this->withToken($plainKey)->postJson(route('api.v1.websites.leads'), ['name' => 'Riya', 'phone' => '+15550001111'])->assertSuccessful();
        $this->assertNull(Conversation::query()->latest('id')->first()->installed_agent_id);

        $live = $this->customAgent('Live Helper');
        $this->withToken($plainKey)->postJson(route('api.v1.websites.leads'), ['name' => 'Aman', 'phone' => '+15550002222'])->assertSuccessful();
        $this->assertSame($live->id, Conversation::query()->latest('id')->first()->installed_agent_id);
    }

    private function customAgent(string $name, InstalledAgentStatus $status = InstalledAgentStatus::Active): InstalledAgent
    {
        return InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => null,
            'whatsapp_account_id' => $this->account->id,
            'name' => $name,
            'status' => $status,
            'config' => ['instructions' => 'Help customers of the clinic.'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function conversation(array $attributes = []): Conversation
    {
        $contact = Contact::query()->firstOrCreate(
            ['business_id' => $this->business->id, 'wa_id' => '15551234567'],
            ['phone' => '+15551234567'],
        );

        return Conversation::factory()->create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'whatsapp_account_id' => $this->account->id,
            'handling_mode' => ConversationHandlingMode::Ai,
            'status' => 'open',
            ...$attributes,
        ]);
    }

    private function event(string $body): WhatsAppMessageReceived
    {
        return new WhatsAppMessageReceived(
            webhookEvent: WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $this->account->id]),
            whatsappAccount: $this->account,
            message: ['from' => '15551234567', 'id' => 'wamid.in.'.uniqid(), 'type' => 'text', 'text' => ['body' => $body]],
            contact: ['wa_id' => '15551234567'],
        );
    }
}
