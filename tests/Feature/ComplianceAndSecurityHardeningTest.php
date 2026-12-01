<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\Message;
use App\Domains\Inbox\Services\HandoverService;
use App\Domains\Integrations\Connectors\BuiltinClinicSchedulerConnector;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Integrations\IntegrationsHub;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ComplianceAndSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_stop_keyword_opts_out_contact_and_blocks_ai_and_staff_sends_until_start(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => fn () => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.out.'.Str::uuid()]],
            ], 200),
        ]);

        $staff = User::factory()->create();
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
        $listener = app(HandleWhatsAppMessageReceived::class);

        // 1. Contact sends STOP -> opted out + 1 compliance ack sent
        $listener->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15551112222',
                'id' => 'wamid.stop.1',
                'type' => 'text',
                'text' => ['body' => 'STOP'],
            ],
            contact: ['wa_id' => '15551112222', 'profile' => ['name' => 'Asha']],
        ));

        $contact = Contact::query()->where('business_id', $business->id)->where('wa_id', '15551112222')->firstOrFail();
        $conversation = Conversation::query()->where('contact_id', $contact->id)->firstOrFail();

        $this->assertTrue($contact->isOptedOut());
        $this->assertSame('opted_out', $contact->opt_in_status);
        $this->assertSame(ConversationHandlingMode::Paused, $conversation->handling_mode);
        Http::assertSentCount(1);

        // 2. Subsequent inbound non-START message does NOT trigger AI or outbound HTTP call
        $listener->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15551112222',
                'id' => 'wamid.blocked.2',
                'type' => 'text',
                'text' => ['body' => 'Hello?'],
            ],
            contact: ['wa_id' => '15551112222', 'profile' => ['name' => 'Asha']],
        ));

        Http::assertSentCount(1);

        // 3. Manual staff reply is blocked while contact is opted out
        $blockedMessage = app(HandoverService::class)->sendHumanReply($conversation, $staff, 'Checking in');
        $this->assertSame('blocked_opted_out', $blockedMessage->delivery_status);
        Http::assertSentCount(1);

        // 4. Contact sends START -> opted back in (still respecting Human/Paused mode or cleared opt-out)
        $listener->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15551112222',
                'id' => 'wamid.start.3',
                'type' => 'text',
                'text' => ['body' => 'START'],
            ],
            contact: ['wa_id' => '15551112222', 'profile' => ['name' => 'Asha']],
        ));

        $contact->refresh();
        $this->assertFalse($contact->isOptedOut());
        $this->assertSame('opted_in', $contact->opt_in_status);
    }

    public function test_24_hour_window_blocks_manual_reply_when_expired(): void
    {
        Http::fake();

        $staff = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($staff->id, ['role' => BusinessRole::Operator->value]);

        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $contact = Contact::factory()->create([
            'business_id' => $business->id,
            'last_inbound_at' => now()->subHours(25),
        ]);

        $conversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'whatsapp_account_id' => $account->id,
            'contact_id' => $contact->id,
            'handling_mode' => ConversationHandlingMode::Human,
        ]);

        $reply = app(HandoverService::class)->sendHumanReply($conversation, $staff, 'Are you still coming?');

        $this->assertSame('blocked_window_closed', $reply->delivery_status);
        Http::assertNothingSent();

        $this->actingAs($staff);

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->set('replyBody', 'Following up')
            ->call('sendReply')
            ->assertSee('24-hour WhatsApp messaging window is closed');
    }

    public function test_duplicate_wamid_is_ignored_and_non_text_media_escalates_to_human(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.ai.reply']],
            ], 200),
        ]);

        $business = Business::factory()->create();
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);
        $listener = app(HandleWhatsAppMessageReceived::class);

        $textEvent = new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15553334444',
                'id' => 'wamid.dup.1',
                'type' => 'text',
                'text' => ['body' => 'Hi clinic'],
            ],
            contact: ['wa_id' => '15553334444', 'profile' => ['name' => 'Dev']],
        );

        // Process twice with the same wamid
        $listener->handle($textEvent);
        $listener->handle($textEvent);

        $this->assertSame(1, Message::query()->where('wamid', 'wamid.dup.1')->count());
        Http::assertSentCount(1);

        // Non-text media (image) escalates to Human instead of sending to LLM
        $listener->handle(new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15553334444',
                'id' => 'wamid.img.2',
                'type' => 'image',
                'image' => ['id' => 'media_123'],
            ],
            contact: ['wa_id' => '15553334444', 'profile' => ['name' => 'Dev']],
        ));

        $conversation = Conversation::query()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame(ConversationHandlingMode::Human, $conversation->handling_mode);
        Http::assertSentCount(1);
    }

    public function test_inbound_rate_limiter_stops_ai_flood_after_threshold(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => fn () => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.ai.'.Str::uuid()]],
            ], 200),
        ]);

        $business = Business::factory()->create();
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);
        $listener = app(HandleWhatsAppMessageReceived::class);
        $phone = '15559990000';

        RateLimiter::clear("wa-inbound:{$account->getKey()}:{$phone}");

        for ($i = 1; $i <= 14; $i++) {
            $listener->handle(new WhatsAppMessageReceived(
                webhookEvent: $webhookEvent,
                whatsappAccount: $account,
                message: [
                    'from' => $phone,
                    'id' => "wamid.flood.{$i}",
                    'type' => 'text',
                    'text' => ['body' => "Message {$i}"],
                ],
                contact: ['wa_id' => $phone, 'profile' => ['name' => 'Spammer']],
            ));
        }

        // At most 12 AI replies dispatched within 60 seconds
        Http::assertSentCount(12);
    }

    public function test_past_date_booking_is_rejected_by_clinic_scheduler(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $business = Business::factory()->create();
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
        ]);

        $connector = app(BuiltinClinicSchedulerConnector::class);
        $result = $connector->createBooking($business, $agent, [
            'patient_name' => 'Riya',
            'patient_phone' => '+15550001111',
            'service_name' => 'Dental Checkup',
            'scheduled_date' => now()->subDay()->toDateString(),
            'scheduled_time' => '10:00',
        ]);

        $this->assertFalse($result->succeeded);
        $this->assertStringContainsString('today or future date', $result->message);
        $this->assertSame(0, Appointment::query()->where('business_id', $business->id)->count());
    }

    public function test_production_webhook_rejects_requests_when_app_secret_is_empty(): void
    {
        config(['whatsapp.app_secret' => '']);
        $this->app->detectEnvironment(fn (): string => 'production');

        $response = $this->postJson(route('webhooks.whatsapp.handle'), [
            'object' => 'whatsapp_business_account',
            'entry' => [],
        ]);

        $response->assertForbidden()
            ->assertJson(['message' => 'Webhook app secret is not configured.']);
    }

    public function test_viewer_is_forbidden_from_inbox_and_integration_mutations_while_operator_can_manage_appointments(): void
    {
        $business = Business::factory()->create();
        $viewer = User::factory()->create();
        $operator = User::factory()->create();

        $business->users()->attach($viewer->id, ['role' => BusinessRole::Viewer->value]);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $contact = Contact::factory()->create(['business_id' => $business->id]);
        $conversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'whatsapp_account_id' => $account->id,
            'contact_id' => $contact->id,
        ]);

        $appointment = Appointment::query()->create([
            'business_id' => $business->id,
            'reference_code' => 'APT-SEC01',
            'patient_name' => 'Kabir',
            'patient_phone' => '+15558889999',
            'service_name' => 'Consultation',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '11:00',
            'status' => AppointmentStatus::PendingApproval,
        ]);

        // Viewer is blocked on TeamInbox & IntegrationsHub mutations
        $this->actingAs($viewer);

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('takeOver')
            ->assertForbidden();

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->set('replyBody', 'Unauthorized')
            ->call('sendReply')
            ->assertForbidden();

        Livewire::test(IntegrationsHub::class)
            ->call('confirmAppointment', $appointment->id)
            ->assertForbidden();

        Livewire::test(IntegrationsHub::class)
            ->set('crmWebhookUrl', 'https://evil.example.test/hook')
            ->call('saveCrmWebhook')
            ->assertForbidden();

        // Operator can confirm appointments, but still cannot modify CRM webhook settings
        $this->actingAs($operator);

        Livewire::test(IntegrationsHub::class)
            ->call('confirmAppointment', $appointment->id)
            ->assertOk()
            ->assertSee('APT-SEC01 confirmed.');

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);

        Livewire::test(IntegrationsHub::class)
            ->set('crmWebhookUrl', 'https://operator.example.test/hook')
            ->call('saveCrmWebhook')
            ->assertForbidden();
    }
}
