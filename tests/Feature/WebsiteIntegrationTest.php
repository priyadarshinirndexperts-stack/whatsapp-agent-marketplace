<?php

namespace Tests\Feature;

use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Integrations\Connectors\BuiltinClinicSchedulerConnector;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Integrations\IntegrationsHub;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_website_api_key_lifecycle_and_inbound_lead_capture_with_meta_guards(): void
    {
        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.tpl.1']],
            ], 200),
            'https://clinic-crm.example.test/webhook' => Http::response(['received' => true], 200),
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create(['name' => 'Smile Care Clinic']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'display_phone_number' => '+1 555 202 3030',
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $this->actingAs($owner);

        // 1. Configure webhook, template settings, and generate hashed API key
        $hub = Livewire::test(IntegrationsHub::class)
            ->set('crmWebhookUrl', 'https://clinic-crm.example.test/webhook')
            ->call('saveCrmWebhook')
            ->assertHasNoErrors()
            ->set('autoSendTemplate', true)
            ->set('templateName', 'lead_welcome')
            ->set('templateLanguage', 'en_US')
            ->call('saveWebsiteSettings')
            ->assertHasNoErrors()
            ->call('generateWebsiteApiKey');

        $plainKey = $hub->get('plainApiKey');
        $this->assertIsString($plainKey);
        $this->assertStringStartsWith('wamp_live_', $plainKey);

        $websiteIntegration = BusinessIntegration::query()
            ->where('business_id', $business->id)
            ->where('provider', WebsiteIntegrationService::PROVIDER_WEBSITE_API)
            ->firstOrFail();

        $this->assertSame(hash('sha256', $plainKey), data_get($websiteIntegration->settings, 'key_hash'));

        RateLimiter::clear("web-leads-biz:{$business->id}");
        RateLimiter::clear("web-lead-wa:{$business->id}:15554443322");

        // 2. Reject invalid Bearer key
        $this->postJson(route('api.v1.websites.leads'), [
            'name' => 'Bad Auth',
            'phone' => '+15554443322',
        ])->assertUnauthorized();

        // 3. Valid consented website lead -> stores Contact (CRM-ready), opens Conversation, sends approved template & dispatches signed webhook
        $response = $this->withToken($plainKey)->postJson(route('api.v1.websites.leads'), [
            'name' => 'Riya Sharma',
            'phone' => '+1 (555) 444-3322',
            'email' => 'riya@example.test',
            'service' => 'Dental Checkup',
            'source_url' => 'https://smileclinic.example.test/book',
            'consent' => true,
            'external_ref' => 'form-101',
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => 'created',
                'whatsapp_template_sent' => true,
            ]);

        $contact = Contact::query()->where('business_id', $business->id)->where('wa_id', '15554443322')->firstOrFail();
        $this->assertNull($contact->last_inbound_at);
        $this->assertSame('website_form', data_get($contact->metadata, 'source'));
        $this->assertSame('new', data_get($contact->metadata, 'crm_stage'));
        $this->assertSame('riya@example.test', data_get($contact->metadata, 'email'));

        $this->assertSame(1, Conversation::query()->where('contact_id', $contact->id)->count());

        // Verify signed outbound lead.captured webhook + template API call were both sent
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://clinic-crm.example.test/webhook'
                && $request->header('X-WAMP-Event')[0] === 'lead.captured'
                && str_starts_with($request->header('X-WAMP-Signature')[0] ?? '', 'sha256=');
        });

        // 4. Duplicate external_ref is idempotent
        $this->withToken($plainKey)->postJson(route('api.v1.websites.leads'), [
            'name' => 'Riya Sharma',
            'phone' => '+15554443322',
            'external_ref' => 'form-101',
        ])->assertOk()->assertJson(['status' => 'duplicate']);

        // 5. Revoking key blocks subsequent website form requests
        Livewire::test(IntegrationsHub::class)->call('revokeWebsiteApiKey');

        $this->withToken($plainKey)->postJson(route('api.v1.websites.leads'), [
            'name' => 'Another Lead',
            'phone' => '+15559998877',
        ])->assertUnauthorized();
    }

    public function test_opted_out_contact_never_receives_website_form_whatsapp_template(): void
    {
        Http::fake();

        $business = Business::factory()->create();
        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $service = app(WebsiteIntegrationService::class);
        $plainKey = $service->generateApiKey($business);
        $service->updateWebsiteSettings($business, [
            'auto_send_template' => true,
            'template_name' => 'lead_welcome',
        ]);

        Contact::factory()->create([
            'business_id' => $business->id,
            'wa_id' => '15557770000',
            'phone' => '+15557770000',
            'opt_in_status' => 'opted_out',
            'opted_out_at' => now(),
        ]);

        $this->withToken($plainKey)->postJson(route('api.v1.websites.leads'), [
            'name' => 'Opted Out User',
            'phone' => '+15557770000',
            'consent' => true,
        ])->assertCreated()->assertJson([
            'whatsapp_template_sent' => false,
        ]);

        Http::assertNothingSent();
    }

    public function test_ssrf_urls_are_rejected_and_appointment_events_dispatch_signed_webhooks(): void
    {
        Http::fake([
            'https://website-backend.example.test/hook' => Http::response(['ok' => true], 200),
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        // Private IP & localhost blocked
        foreach (['http://127.0.0.1/admin', 'http://169.254.169.254/latest/meta-data', 'http://localhost:8080/hook'] as $unsafeUrl) {
            Livewire::test(IntegrationsHub::class)
                ->set('crmWebhookUrl', $unsafeUrl)
                ->call('saveCrmWebhook')
                ->assertHasErrors(['crmWebhookUrl']);
        }

        // Valid URL saved + test webhook works
        Livewire::test(IntegrationsHub::class)
            ->set('crmWebhookUrl', 'https://website-backend.example.test/hook')
            ->call('saveCrmWebhook')
            ->assertHasNoErrors()
            ->call('testCrmWebhook')
            ->assertSee('Test webhook delivered (200).');

        // Appointment booking dispatches appointment.created + confirmation dispatches appointment.confirmed
        $template = AgentTemplate::factory()->create();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
        ]);

        $result = app(BuiltinClinicSchedulerConnector::class)->createBooking($business, $agent, [
            'patient_name' => 'Meera',
            'patient_phone' => '+15556667777',
            'service_name' => 'Checkup',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:30',
        ]);

        $this->assertTrue($result->succeeded);

        $appointment = Appointment::query()->where('reference_code', $result->externalRef)->firstOrFail();
        $this->assertSame(AppointmentStatus::PendingApproval, $appointment->status);

        Livewire::test(IntegrationsHub::class)
            ->call('confirmAppointment', $appointment->id)
            ->assertSee('confirmed.');

        Http::assertSent(fn (Request $req): bool => ($req->header('X-WAMP-Event')[0] ?? '') === 'webhook.test');
        Http::assertSent(fn (Request $req): bool => ($req->header('X-WAMP-Event')[0] ?? '') === 'appointment.created');
        Http::assertSent(fn (Request $req): bool => ($req->header('X-WAMP-Event')[0] ?? '') === 'appointment.confirmed');
    }

    public function test_website_widget_script_serves_safe_wa_me_bubble_when_connected(): void
    {
        $business = Business::factory()->create([
            'name' => 'CarePlus Clinic',
            'slug' => 'careplus-clinic',
        ]);

        // Without connected WhatsApp line
        $this->get(route('widget.whatsapp.js', $business->slug))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
            ->assertSee('WhatsApp widget inactive');

        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'display_phone_number' => '+1 (555) 888-9900',
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        app(WebsiteIntegrationService::class)->updateWebsiteSettings($business, [
            'widget_greeting' => 'Hello <script>alert(1)</script> Clinic',
        ]);

        $response = $this->get(route('widget.whatsapp.js', $business->slug));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
            ->assertSee('https://wa.me/15558889900?text=')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_website_widget_uses_fallback_widget_phone_when_connected_account_lacks_display_number(): void
    {
        $business = Business::factory()->create([
            'name' => 'Fallback Clinic',
            'slug' => 'fallback-clinic',
        ]);

        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'display_phone_number' => null,
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $this->get(route('widget.whatsapp.js', $business->slug))
            ->assertOk()
            ->assertSee('WhatsApp widget inactive');

        app(WebsiteIntegrationService::class)->updateWebsiteSettings($business, [
            'widget_phone' => '+91 98765 43210',
            'widget_greeting' => 'Hello Fallback Clinic',
        ]);

        $this->get(route('widget.whatsapp.js', $business->slug))
            ->assertOk()
            ->assertSee('https://wa.me/919876543210?text=Hello%20Fallback%20Clinic');
    }
}
