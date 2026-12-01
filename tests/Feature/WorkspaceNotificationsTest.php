<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Models\McpConnection;
use App\Domains\Integrations\Services\McpToolSync;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Layout\NotificationBell;
use App\Models\Business;
use App\Models\User;
use App\Notifications\WorkspaceAlertNotification;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspaceNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_handover_notifies_operators_and_not_viewers_or_other_workspaces(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => fn () => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.out.'.Str::uuid()]],
            ], 200),
        ]);

        $business = Business::factory()->create(['name' => 'CarePlus Clinic']);
        $owner = User::factory()->create();
        $operator = User::factory()->create();
        $viewer = User::factory()->create();
        $otherOwner = User::factory()->create();

        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);
        $business->users()->attach($viewer->id, ['role' => BusinessRole::Viewer->value]);

        $otherBusiness = Business::factory()->create();
        $otherBusiness->users()->attach($otherOwner->id, ['role' => BusinessRole::Owner->value]);

        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);

        app(HandleWhatsAppMessageReceived::class)->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15551112222',
                'id' => 'wamid.handover.1',
                'type' => 'text',
                'text' => ['body' => 'I want to talk to a real person please'],
            ],
            contact: ['wa_id' => '15551112222', 'profile' => ['name' => 'Asha']],
        ));

        $conversation = Conversation::query()->where('business_id', $business->id)->sole();

        $this->assertSame(1, $owner->unreadNotifications()->count());
        $this->assertSame(1, $operator->unreadNotifications()->count());
        $this->assertSame(0, $viewer->unreadNotifications()->count());
        $this->assertSame(0, $otherOwner->unreadNotifications()->count());

        $notification = $operator->unreadNotifications()->firstOrFail();
        $this->assertSame('ai_handover', $notification->data['category']);
        $this->assertSame('urgent', $notification->data['severity']);
        $this->assertStringContainsString('Asha', $notification->data['title']);
        $this->assertSame(route('inbox.index', ['conversation' => $conversation->id]), $notification->data['url']);
    }

    public function test_notification_bell_polls_dispatches_push_event_and_opens_target_conversation(): void
    {
        $business = Business::factory()->create();
        $operator = User::factory()->create();
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $conversationOne = Conversation::factory()->create(['business_id' => $business->id]);
        $conversationTwo = Conversation::factory()->create(['business_id' => $business->id]);

        $this->actingAs($operator);

        $bell = Livewire::test(NotificationBell::class);
        $this->travel(2)->seconds();

        $operator->notify(new WorkspaceAlertNotification(
            businessId: $business->id,
            category: 'ai_handover',
            title: 'AI handover: Meera',
            body: 'Customer requested staff.',
            url: route('inbox.index', ['conversation' => $conversationOne->id]),
            severity: 'urgent',
        ));

        $notification = $operator->unreadNotifications()->sole();

        $bell->call('pollNotifications')
            ->assertDispatched(
                'workspace-push-notification',
                id: $notification->id,
                title: 'AI handover: Meera',
                category: 'ai_handover',
                severity: 'urgent',
            )
            ->assertSee('AI handover: Meera')
            ->call('openNotification', $notification->id)
            ->assertRedirect(route('inbox.index', ['conversation' => $conversationOne->id]));

        $this->assertNotNull($notification->fresh()->read_at);

        $this->get(route('inbox.index', ['conversation' => $conversationOne->id]))
            ->assertOk();

        $inbox = Livewire::withQueryParams(['conversation' => $conversationOne->id])
            ->test(TeamInbox::class);
        $this->assertSame($conversationOne->id, $inbox->get('selectedConversationId'));
        $this->assertNotSame($conversationTwo->id, $inbox->get('selectedConversationId'));
    }

    public function test_delivery_failure_and_confirmed_website_booking_notify_operators(): void
    {
        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics', 'timezone' => 'UTC']);
        $owner = User::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => null,
            'whatsapp_account_id' => $account->id,
            'name' => 'Clinic Desk',
            'status' => InstalledAgentStatus::Active,
        ]);

        $mcpUrl = 'https://clinic.example.test/mcp';
        $connection = McpConnection::query()->create([
            'installed_agent_id' => $agent->id,
            'url' => $mcpUrl,
            'status' => IntegrationStatus::Connected,
        ]);

        $llmReplies = [
            ['content' => 'Confirming...', 'tool_calls' => [[
                'id' => 'call_1',
                'type' => 'function',
                'function' => ['name' => 'book_appointment', 'arguments' => json_encode([
                    'patient_name' => 'Riya',
                    'patient_phone' => '+15551234567',
                    'appointment_date' => '2026-12-04',
                    'time_slot' => '11:00',
                ])],
            ]]],
            ['content' => 'Your booking is confirmed.'],
        ];

        Http::fake(function (Request $request) use ($mcpUrl, &$llmReplies) {
            if (str_contains($request->url(), 'llm.example')) {
                $reply = array_shift($llmReplies) ?? ['content' => 'Done.'];

                return Http::response(['choices' => [['message' => $reply]]]);
            }

            if ($request->url() === $mcpUrl) {
                if ($request['method'] === 'notifications/initialized') {
                    return Http::response('', 202);
                }

                $result = match ($request['method']) {
                    'initialize' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => []]],
                    'tools/list' => ['tools' => [[
                        'name' => 'book_appointment',
                        'description' => 'Book appointment.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'patient_name' => ['type' => 'string'],
                                'patient_phone' => ['type' => 'string'],
                                'appointment_date' => ['type' => 'string'],
                                'time_slot' => ['type' => 'string'],
                            ],
                            'required' => ['patient_name', 'patient_phone', 'appointment_date', 'time_slot'],
                        ],
                    ]]],
                    default => ['content' => [['type' => 'text', 'text' => json_encode([
                        'appointment' => [
                            'id' => 11,
                            'patient_name' => 'Riya',
                            'patient_phone' => '+15551234567',
                            'appointment_date' => '2026-12-04',
                            'time_slot' => '11:00',
                            'status' => 'scheduled',
                        ],
                    ])]]],
                };

                return Http::response(
                    (string) json_encode(['jsonrpc' => '2.0', 'id' => $request['id'] ?? 1, 'result' => $result]),
                    200,
                    ['Mcp-Session-Id' => 'session-1', 'Content-Type' => 'application/json'],
                );
            }

            if (str_contains($request->url(), 'graph.facebook.com')) {
                return Http::response(['error' => ['message' => 'Meta down']], 500);
            }

            return Http::response([], 404);
        });

        app(McpToolSync::class)->sync($connection);
        $connection->tools()->update(['is_enabled' => true, 'kind' => ToolKind::Booking, 'date_argument' => 'appointment_date', 'time_argument' => 'time_slot']);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);
        $listener = app(HandleWhatsAppMessageReceived::class);

        $listener->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: ['from' => '15551234567', 'id' => 'wamid.book.1', 'type' => 'text', 'text' => ['body' => 'Book Riya on 2026-12-04 at 11:00']],
            contact: ['wa_id' => '15551234567', 'profile' => ['name' => 'Riya']],
        ));

        // First outbound failed -> delivery_failed notification.
        $this->assertTrue($owner->notifications()->get()->contains(fn ($n): bool => ($n->data['category'] ?? '') === 'delivery_failed'));

        $listener->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: ['from' => '15551234567', 'id' => 'wamid.book.2', 'type' => 'text', 'text' => ['body' => 'yes']],
            contact: ['wa_id' => '15551234567', 'profile' => ['name' => 'Riya']],
        ));

        // Confirmed booking -> appointment_booked notification.
        $this->assertTrue($owner->notifications()->get()->contains(fn ($n): bool => ($n->data['category'] ?? '') === 'appointment_booked'));

        $this->actingAs($owner);
        Livewire::test(NotificationBell::class)
            ->call('markAllAsRead');

        $this->assertSame(0, $owner->unreadNotifications()->count());
    }

    public function test_notifications_push_artisan_command_dispatches_notification(): void
    {
        $business = Business::factory()->create(['name' => 'Test Clinic']);
        $owner = User::factory()->create(['email' => 'owner@clinic.test']);
        $viewer = User::factory()->create(['email' => 'viewer@clinic.test']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($viewer->id, ['role' => BusinessRole::Viewer->value]);

        $this->artisan('notifications:push', [
            '--title' => 'CMD Handover Test',
            '--body' => 'Triggered from CLI',
        ])->assertSuccessful();

        $this->assertSame(1, $owner->unreadNotifications()->count());
        $this->assertSame('CMD Handover Test', $owner->unreadNotifications()->firstOrFail()->data['title']);
        $this->assertSame(0, $viewer->unreadNotifications()->count());
    }
}
