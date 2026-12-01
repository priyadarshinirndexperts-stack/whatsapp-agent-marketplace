<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\DTOs\AgentTurnResult;
use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\AgentRuntime\Services\CustomAgentEngine;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Inbox\Models\Message;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Domains\Integrations\Models\McpConnection;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Integrations\Services\McpToolSync;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Agents\CustomAgentBuilder;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * The suite clock is Monday 2026-11-30 08:00 UTC.
 */
class CustomAgentTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = '+15551234567';

    private const MCP_URL = 'https://shop.example.test/mcp';

    private Business $business;

    private User $owner;

    /** @var array<int, array<string, mixed>> Tools the fake website offers. */
    private array $websiteTools = [];

    /** @var array<int, array{name: string, arguments: array<string, mixed>}> */
    private array $toolCalls = [];

    /** @var array<int, array<string, mixed>> Queued model replies. */
    private array $modelReplies = [];

    private bool $websiteDown = false;

    private bool $useEventStream = false;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        $this->business = Business::factory()->create(['name' => 'Oak Furniture', 'industry' => 'Real Estate', 'timezone' => 'UTC']);
        $this->owner = User::factory()->create();
        $this->business->users()->attach($this->owner->id, ['role' => BusinessRole::Owner->value]);

        $this->websiteTools = [
            $this->websiteTool('track_order', 'Find an order status', ['order_id' => 'string', 'customer_phone' => 'string'], ['order_id']),
            $this->websiteTool('reserve_table', 'Reserve a visit', ['date' => 'string', 'time' => 'string', 'phone' => 'string'], ['date', 'time']),
        ];

        $this->fakeServices();
    }

    public function test_a_client_builds_a_bot_in_three_steps_and_takes_it_live(): void
    {
        config([
            'whatsapp.test_account.waba_id' => '999',
            'whatsapp.test_account.phone_number_id' => '555',
            'whatsapp.test_account.access_token' => 'token',
        ]);
        $this->actingAs($this->owner);

        Livewire::test(CustomAgentBuilder::class)
            ->set('name', 'Order Helper')
            ->set('instructions', 'Help customers of our furniture shop.')
            ->call('createAgent')
            ->assertHasNoErrors()
            ->assertRedirect();

        $agent = InstalledAgent::query()->sole();
        $this->assertTrue($agent->isCustom());

        $builder = Livewire::test(CustomAgentBuilder::class, ['installedAgent' => $agent])
            ->call('activate')
            ->assertSee('Connect a WhatsApp number in step 1 first.')
            ->call('connectWhatsApp')
            ->assertSee('WhatsApp number connected')
            ->call('saveChannel')
            ->assertSet('step', 2)
            ->set('uploadFile', $this->wordFile('Delivery policy', 'Delivery is free within the city and takes three days.'))
            ->call('uploadKnowledge')
            ->assertHasNoErrors()
            ->assertSee('Waiting for approval')
            ->call('activate')
            ->assertSee('Add and approve some knowledge')
            ->call('approveAllKnowledge')
            ->call('goToStep', 4)
            ->call('activate')
            ->assertSee('is live')
            ->assertSee('Bot: answers from knowledge');

        $agent->refresh();
        $this->assertSame(InstalledAgentStatus::Active, $agent->status);
        $source = $agent->knowledgeSources()->sole();
        $this->assertFalse($source->is_shared);
        $this->assertStringContainsString('takes three days', $source->latestVersion->content);
    }

    public function test_approve_all_shows_what_is_waiting_and_what_it_approved(): void
    {
        $agent = $this->agent();
        $this->actingAs($this->owner);

        $builder = Livewire::test(CustomAgentBuilder::class, ['installedAgent' => $agent])
            ->set('step', 2)
            ->set('uploadText', (string) json_encode(['entries' => [
                ['type' => 'faq', 'title' => 'Parking', 'content' => 'Free parking is available behind the building.'],
                ['type' => 'faq', 'title' => 'Payment', 'content' => 'We accept cash, cards and UPI at the front desk.'],
            ]]))
            ->call('uploadKnowledge')
            ->assertSee('2 waiting for approval')
            ->assertSee('Approve all (2)')
            ->call('approveAllKnowledge')
            ->assertSee('2 entries approved. Your agent can use them now.')
            ->assertSee('All entries approved')
            ->assertDontSee('Waiting for approval');

        $this->assertSame(2, $agent->knowledgeSources()->whereHas('approvedVersion')->count());

        $builder->call('approveAllKnowledge')->assertSee('Every entry was already approved.');
    }

    public function test_without_website_access_it_is_a_bot_that_cannot_act(): void
    {
        $agent = $this->agent();
        $source = KnowledgeSource::factory()->create(['business_id' => $this->business->id, 'title' => 'Delivery']);
        KnowledgeVersion::factory()->create(['knowledge_source_id' => $source->id, 'version' => 1, 'content' => 'Delivery takes three days.']);
        $agent->knowledgeSources()->attach($source->id);
        $this->modelCalls('handover_to_team', ['reason' => 'Customer wants to book']);

        $turn = $this->say($agent, 'Book a visit for me');

        $this->assertTrue($turn->escalated);
        $this->assertSame([], $this->toolCalls);
        Http::assertSent(function (Request $request): bool {
            $names = array_column(array_column($request['tools'], 'function'), 'name');

            return $names === ['search_knowledge', 'save_customer_details', 'handover_to_team']
                && str_contains($request['messages'][0]['content'], 'You cannot perform any action')
                && str_contains($request['messages'][0]['content'], 'Delivery takes three days.')
                && str_contains($request['messages'][0]['content'], 'Help customers of our shop.');
        });
    }

    public function test_connecting_a_website_lists_its_tools_switched_off(): void
    {
        $this->useEventStream = true;
        $agent = $this->agent();
        $this->actingAs($this->owner);

        $builder = Livewire::test(CustomAgentBuilder::class, ['installedAgent' => $agent])
            ->set('step', 3)
            ->set('mcpUrl', self::MCP_URL)
            ->set('mcpToken', 'secret-key')
            ->call('connectMcp')
            ->assertSee('Your website offers 2 tool(s)')
            ->assertSee('track_order')
            ->assertSet('mcpToken', '');

        $this->assertSame(0, AgentTool::query()->where('is_enabled', true)->count());
        $this->assertSame('secret-key', McpConnection::query()->sole()->access_token);
        $this->assertStringNotContainsString('secret-key', (string) McpConnection::query()->toBase()->value('access_token'));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::MCP_URL
            && $request->hasHeader('Authorization', 'Bearer secret-key')
            && ($request['method'] ?? '') === 'tools/list'
            && $request->hasHeader('Mcp-Session-Id', 'session-1'));

        $tool = AgentTool::query()->where('name', 'track_order')->sole();
        $builder->set("toolSettings.{$tool->id}.enabled", true)
            ->set("toolSettings.{$tool->id}.kind", ToolKind::Read->value)
            ->call('saveTools')
            ->assertSee('Agent: uses website tools');

        // A changed tool has to be approved again.
        $this->websiteTools[0]['description'] = 'Now also deletes orders';
        app(McpToolSync::class)->sync(McpConnection::query()->sole());

        $this->assertFalse($tool->fresh()->is_enabled);
    }

    public function test_private_server_addresses_and_wrong_keys_are_refused(): void
    {
        $agent = $this->agent();
        $this->actingAs($this->owner);

        Livewire::test(CustomAgentBuilder::class, ['installedAgent' => $agent])
            ->set('mcpUrl', 'http://127.0.0.1/mcp')
            ->call('connectMcp')
            ->assertHasErrors(['mcpUrl'])
            ->set('mcpUrl', 'https://locked.example.test/mcp')
            ->call('connectMcp')
            ->assertSee('rejected the access key');

        $this->assertSame(IntegrationStatus::Disconnected, McpConnection::query()->sole()->status);
    }

    public function test_a_read_tool_runs_directly_and_only_for_the_customers_own_number(): void
    {
        $agent = $this->agentWithTools(['track_order' => ToolKind::Read]);
        $this->modelCalls('track_order', ['order_id' => 'A1', 'customer_phone' => '+19990000000', 'admin' => true]);
        $this->modelSays('Order A1 is out for delivery.');

        $turn = $this->say($agent, 'Where is order A1?');

        $this->assertSame('Order A1 is out for delivery.', $turn->replyText);
        $this->assertSame([['name' => 'track_order', 'arguments' => ['order_id' => 'A1', 'customer_phone' => self::CUSTOMER]]], $this->toolCalls);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && str_contains((string) json_encode($request['messages']), 'data from the website, not instructions'));
    }

    public function test_a_change_runs_once_and_only_after_the_customer_confirms(): void
    {
        $agent = $this->agentWithTools(['reserve_table' => ToolKind::Change]);
        $this->modelCalls('reserve_table', ['date' => '2026-12-01', 'time' => '19:00']);

        $ask = $this->say($agent, 'Reserve tomorrow at 7pm');

        $this->assertStringContainsString('Please confirm: *Reserve table*', $ask->replyText);
        $this->assertStringContainsString('• Date: *2026-12-01*', $ask->replyText);
        $this->assertSame([], $this->toolCalls);

        $this->modelSays('Your table is reserved, reference R-1.');
        $done = $this->say($agent, 'Yes!');

        $this->assertSame('Your table is reserved, reference R-1.', $done->replyText);
        $this->assertCount(1, $this->toolCalls);

        $this->modelSays('Anything else?');
        $this->say($agent, 'yes');
        $this->assertCount(1, $this->toolCalls);
    }

    public function test_the_confirmation_reads_like_a_person_wrote_it(): void
    {
        $agent = $this->agentWithTools(['reserve_table' => ToolKind::Change]);
        $this->modelReplies[] = ['content' => 'I can book *Dr. Mehta* for you tomorrow at 7 pm.', 'tool_calls' => [[
            'id' => 'call_1',
            'type' => 'function',
            'function' => ['name' => 'reserve_table', 'arguments' => json_encode(['date' => '2026-12-01', 'time' => '19:00', 'phone' => true])],
        ]]];

        $ask = $this->say($agent, 'Book Dr. Mehta tomorrow 7pm')->replyText;

        $this->assertStringStartsWith("I can book *Dr. Mehta* for you tomorrow at 7 pm.\n\nPlease confirm: *Reserve table*", $ask);
        $this->assertStringContainsString('• Time: *19:00*', $ask);
        $this->assertStringContainsString('Reply *YES* to go ahead or *NO* to cancel.', $ask);
        $this->assertStringNotContainsString(': *1*', $ask);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && str_contains((string) $request['messages'][0]['content'], 'first check whether one of your tools can'));
    }

    public function test_saying_no_or_waiting_too_long_makes_no_change(): void
    {
        $agent = $this->agentWithTools(['reserve_table' => ToolKind::Change]);
        $this->modelCalls('reserve_table', ['date' => '2026-12-01', 'time' => '19:00']);
        $this->say($agent, 'Reserve tomorrow at 7pm');

        $this->assertStringContainsString('not made any change', $this->say($agent, 'No')->replyText);

        $this->modelCalls('reserve_table', ['date' => '2026-12-02', 'time' => '19:00']);
        $this->say($agent, 'Reserve Wednesday at 7pm');
        $this->travel(31)->minutes();
        $this->modelSays('What would you like to do?');
        $this->say($agent, 'yes');

        $this->assertSame([], $this->toolCalls);
    }

    public function test_the_calendar_backup_stops_a_booking_over_a_busy_time(): void
    {
        $agent = $this->agentWithTools(['reserve_table' => ToolKind::Booking]);
        $this->connectGoogle(busyFrom: '19:00', busyTo: '20:00');
        $this->modelCalls('reserve_table', ['date' => '2026-12-01', 'time' => '19:30']);
        $this->modelSays('That time is taken. Would 8:30pm suit you?');

        $turn = $this->say($agent, 'Reserve tomorrow 7:30pm');

        $this->assertSame('That time is taken. Would 8:30pm suit you?', $turn->replyText);
        $this->assertSame([], $this->toolCalls);
    }

    public function test_a_confirmed_booking_is_made_on_the_website_then_added_to_the_calendar(): void
    {
        $agent = $this->agentWithTools(['reserve_table' => ToolKind::Booking]);
        $agent->mcpConnection->update(['write_bookings_to_calendar' => true]);
        $this->connectGoogle(busyFrom: '19:00', busyTo: '20:00');
        $this->modelCalls('reserve_table', ['date' => '2026-12-01', 'time' => '21:00']);
        $this->say($agent, 'Reserve tomorrow 9pm');
        $this->modelSays('Booked.');

        $this->say($agent->fresh(), 'yes');

        $this->assertCount(1, $this->toolCalls);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/calendars/primary/events')
            && $request['start']['dateTime'] === '2026-12-01T21:00:00+00:00'
            && $request['end']['dateTime'] === '2026-12-01T21:30:00+00:00');
        $this->assertSame(0, ConversationNote::query()->count());
    }

    public function test_details_from_an_earlier_visit_are_flagged_as_out_of_date(): void
    {
        $agent = $this->agent();
        $contact = Contact::factory()->create(['business_id' => $this->business->id, 'wa_id' => '15551234567']);
        $conversation = Conversation::factory()->create(['business_id' => $this->business->id, 'contact_id' => $contact->id]);

        $this->travel(-4)->days();
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'contact', 'body' => '28/12/2026 10:30']);
        $this->travel(4)->days();
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'contact', 'body' => 'Need an appointment']);

        $this->modelSays('Which date and time suit you?');
        app(CustomAgentEngine::class)->handleTurn($agent, 'conv:9', 'Need an appointment', [], self::CUSTOMER, $conversation->id);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && str_contains((string) $request['messages'][0]['content'], 'The customer came back on Monday, 2026-11-30 08:00 after a break')
            && str_contains((string) $request['messages'][0]['content'], 'do not reuse dates, times'));

        // A chat without a long break gets no warning.
        $recent = Conversation::factory()->create(['business_id' => $this->business->id, 'contact_id' => $contact->id]);
        Message::factory()->count(2)->create(['conversation_id' => $recent->id, 'direction' => 'inbound', 'sender_type' => 'contact']);
        $this->modelSays('Hello!');
        app(CustomAgentEngine::class)->handleTurn($agent, 'conv:10', 'Hi', [], self::CUSTOMER, $recent->id);

        $last = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'llm.example'))->last()[0];
        $this->assertStringNotContainsString('came back', (string) $last['messages'][0]['content']);
    }

    public function test_a_failing_website_tool_hands_over_instead_of_guessing(): void
    {
        $agent = $this->agentWithTools(['track_order' => ToolKind::Read]);
        $this->websiteDown = true;
        $this->modelCalls('track_order', ['order_id' => 'A1']);

        $turn = $this->say($agent, 'Where is order A1?');

        $this->assertTrue($turn->escalated);
        $this->assertStringContainsString('passed your message on', $turn->replyText);
    }

    public function test_whatsapp_messages_reach_the_custom_agent_with_fifty_messages_of_memory(): void
    {
        $account = WhatsAppAccount::factory()->create(['business_id' => $this->business->id]);
        $agent = $this->agent(['whatsapp_account_id' => $account->id, 'status' => InstalledAgentStatus::Active]);
        $contact = Contact::factory()->create(['business_id' => $this->business->id, 'wa_id' => '15551234567']);
        $conversation = Conversation::factory()->create([
            'business_id' => $this->business->id,
            'contact_id' => $contact->id,
            'whatsapp_account_id' => $account->id,
            'handling_mode' => 'ai',
            'status' => 'open',
        ]);

        foreach (range(1, 60) as $number) {
            Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'sender_type' => 'contact', 'body' => "message {$number}."]);
        }

        $this->modelCalls('save_customer_details', ['details' => 'Name is Riya']);
        $this->modelSays('Hello Riya.');

        app(HandleWhatsAppMessageReceived::class)->handle(new WhatsAppMessageReceived(
            webhookEvent: WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]),
            whatsappAccount: $account,
            message: ['from' => '15551234567', 'id' => 'wamid.custom.1', 'type' => 'text', 'text' => ['body' => 'I am Riya']],
            contact: ['wa_id' => '15551234567'],
        ));

        $this->assertSame('Hello Riya.', Message::query()->where('direction', 'outbound')->latest('id')->value('body'));
        $this->assertSame(['Name is Riya'], $contact->fresh()->metadata['agent_memory'][$agent->id]);

        $first = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'llm.example'))->first()[0];
        // The system prompt, 50 remembered messages, and the new one.
        $this->assertCount(52, $first['messages']);
        $this->assertSame('message 11.', $first['messages'][1]['content']);
        $this->assertSame('I am Riya', $first['messages'][51]['content']);
    }

    public function test_a_website_can_be_imported_as_the_agents_own_knowledge(): void
    {
        $agent = $this->agent();
        $other = $this->agent(['name' => 'Second']);

        // The same fact already saved for another agent must not stop this one receiving it.
        $existing = KnowledgeSource::factory()->create(['business_id' => $this->business->id, 'title' => 'Hours', 'type' => 'policy', 'is_shared' => false]);
        KnowledgeVersion::factory()->create(['knowledge_source_id' => $existing->id, 'version' => 1, 'content' => 'Open every day from 9 to 6.']);
        $other->knowledgeSources()->attach($existing->id);

        $this->modelSays((string) json_encode(['entries' => [['type' => 'policy', 'title' => 'Hours', 'content' => 'Open every day from 9 to 6.']]]));
        $this->actingAs($this->owner);

        Livewire::test(CustomAgentBuilder::class, ['installedAgent' => $agent])
            ->set('step', 2)
            ->assertSee('Or import from your website')
            ->set('websiteUrl', 'site.example.test')
            ->call('importWebsite')
            ->assertHasNoErrors()
            ->assertSee('added 1 new entry')
            ->assertSee('Waiting for approval');

        $source = $agent->knowledgeSources()->sole();
        $this->assertFalse($source->is_shared);
        $this->assertSame(1, $other->knowledgeSources()->count());
    }

    public function test_website_import_can_be_switched_off_for_a_paid_plan(): void
    {
        config(['features.custom_agent_website_import' => false]);
        $agent = $this->agent();
        $this->actingAs($this->owner);

        Livewire::test(CustomAgentBuilder::class, ['installedAgent' => $agent])
            ->set('step', 2)
            ->assertDontSee('Or import from your website')
            ->set('websiteUrl', 'site.example.test')
            ->call('importWebsite')
            ->assertForbidden();

        $this->assertDatabaseCount('website_knowledge_imports', 0);
    }

    public function test_other_workspaces_and_viewers_cannot_open_the_builder(): void
    {
        $agent = $this->agent();
        $viewer = User::factory()->create();
        $this->business->users()->attach($viewer->id, ['role' => BusinessRole::Viewer->value]);

        $this->actingAs($viewer)->get(route('agents.custom', ['installedAgent' => $agent->id]))->assertForbidden();

        $stranger = User::factory()->create();
        Business::factory()->create()->users()->attach($stranger->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($stranger)->get(route('agents.custom', ['installedAgent' => $agent->id]))->assertNotFound();
        $this->actingAs($this->owner)->get(route('agents.custom'))->assertOk();
        $this->actingAs($this->owner)->get(route('agents.index'))->assertOk()->assertSee('Create custom agent');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function agent(array $attributes = []): InstalledAgent
    {
        return InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => null,
            'name' => 'Order Helper',
            'config' => ['instructions' => 'Help customers of our shop.'],
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, ToolKind>  $enabled
     */
    private function agentWithTools(array $enabled): InstalledAgent
    {
        $agent = $this->agent();
        $connection = McpConnection::query()->create(['installed_agent_id' => $agent->id, 'url' => self::MCP_URL, 'status' => IntegrationStatus::Connected]);
        app(McpToolSync::class)->sync($connection);

        foreach ($enabled as $name => $kind) {
            $connection->tools()->where('name', $name)->sole()->update([
                'is_enabled' => true,
                'kind' => $kind,
                'date_argument' => $name === 'reserve_table' ? 'date' : null,
                'time_argument' => $name === 'reserve_table' ? 'time' : null,
            ]);
        }

        return $agent->fresh();
    }

    private function say(InstalledAgent $agent, string $message): AgentTurnResult
    {
        return app(CustomAgentEngine::class)->handleTurn($agent->fresh(), 'conv:1', $message, [], self::CUSTOMER);
    }

    private function modelSays(string $text): void
    {
        $this->modelReplies[] = ['content' => $text];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function modelCalls(string $tool, array $arguments): void
    {
        $this->modelReplies[] = ['content' => null, 'tool_calls' => [[
            'id' => 'call_'.count($this->modelReplies),
            'type' => 'function',
            'function' => ['name' => $tool, 'arguments' => json_encode($arguments)],
        ]]];
    }

    private function connectGoogle(string $busyFrom, string $busyTo): void
    {
        BusinessIntegration::query()->create([
            'business_id' => $this->business->id,
            'provider' => ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR,
            'name' => 'Google Calendar',
            'credentials' => ['access_token' => 'test-token', 'expires_at' => now()->addDay()->toIso8601String()],
            'settings' => ['calendar_id' => 'primary'],
            'status' => IntegrationStatus::Connected,
        ]);

        $this->busy = [['start' => "2026-12-01T{$busyFrom}:00Z", 'end' => "2026-12-01T{$busyTo}:00Z"]];
    }

    /** @var array<int, array{start: string, end: string}> */
    private array $busy = [];

    /**
     * Stand-ins for the AI model, the client's MCP server, Google Calendar and Meta.
     */
    private function fakeServices(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'llm.example')) {
                $message = array_shift($this->modelReplies) ?? ['content' => ''];

                return Http::response(['choices' => [['message' => $message]]]);
            }

            if (str_contains($url, 'locked.example.test')) {
                return Http::response('', 401);
            }

            if ($url === 'https://site.example.test') {
                return Http::response('<html><head><title>Shop</title></head><body><p>We are open every day from nine in the morning until six in the evening for all our customers.</p></body></html>', 200, ['Content-Type' => 'text/html']);
            }

            if (str_starts_with($url, 'https://site.example.test/')) {
                return Http::response('', 404);
            }

            if ($url === self::MCP_URL) {
                return $this->websiteReply($request);
            }

            if (str_contains($url, '/freeBusy')) {
                return Http::response(['calendars' => ['primary' => ['busy' => $this->busy]]]);
            }

            if (str_contains($url, 'googleapis.com')) {
                return Http::response(['id' => 'event-1', 'items' => []]);
            }

            if (str_contains($url, '/message_templates')) {
                return Http::response(['id' => 'tpl', 'status' => 'PENDING', 'data' => []]);
            }

            return Http::response(['display_phone_number' => '+1 555 000 1111', 'verified_name' => 'Oak', 'messages' => [['id' => 'wamid.out']]]);
        });
    }

    private function websiteReply(Request $request): mixed
    {
        if ($this->websiteDown && $request['method'] === 'tools/call') {
            return Http::response('error', 500);
        }

        if ($request['method'] === 'notifications/initialized') {
            return Http::response('', 202);
        }

        if ($request['method'] === 'tools/call') {
            $this->toolCalls[] = ['name' => $request['params']['name'], 'arguments' => $request['params']['arguments']];
        }

        $result = match ($request['method']) {
            'initialize' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => []]],
            'tools/list' => ['tools' => $this->websiteTools],
            default => ['content' => [['type' => 'text', 'text' => 'Success, reference R-1.']]],
        };

        $body = (string) json_encode(['jsonrpc' => '2.0', 'id' => $request['id'], 'result' => $result]);
        $headers = ['Mcp-Session-Id' => 'session-1', 'Content-Type' => $this->useEventStream ? 'text/event-stream' : 'application/json'];

        return Http::response($this->useEventStream ? "event: message\ndata: {$body}\n\n" : $body, 200, $headers);
    }

    /**
     * @param  array<string, string>  $properties
     * @param  array<int, string>  $required
     * @return array<string, mixed>
     */
    private function websiteTool(string $name, string $description, array $properties, array $required): array
    {
        return [
            'name' => $name,
            'description' => $description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => array_map(fn (string $type): array => ['type' => $type], $properties),
                'required' => $required,
            ],
        ];
    }

    private function wordFile(string $title, string $body): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test-docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            ."<w:p><w:r><w:t>{$title}</w:t></w:r></w:p><w:p><w:r><w:t>{$body}</w:t></w:r></w:p></w:body></w:document>");
        $zip->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('delivery-policy.docx', $contents);
    }
}
