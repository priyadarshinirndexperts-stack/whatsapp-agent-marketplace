<?php

namespace Tests\Feature;

use App\Domains\Integrations\Connectors\BuiltinClinicSchedulerConnector;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Enums\BusinessRole;
use App\Livewire\Admin\PlatformOverview;
use App\Livewire\Integrations\CalendarIntegrations;
use App\Models\Business;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ExternalCalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_ical_feed_busy_events_block_conflicting_slots_and_prevent_booking(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create([
            'name' => 'Zen Salon',
            'industry' => 'Salons, Gyms & Local Services',
            'timezone' => 'UTC',
        ]);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $tomorrow = now()->addDay();
        $icalDate = $tomorrow->format('Ymd');

        $icsBody = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'BEGIN:VEVENT',
            "DTSTART:{$icalDate}T103000Z",
            "DTEND:{$icalDate}T113000Z",
            'SUMMARY:Offline Bridal Appointment',
            'END:VEVENT',
            'END:VCALENDAR',
        ]);

        Http::fake([
            'https://calendar.example.test/feed.ics' => Http::response($icsBody, 200),
        ]);

        $this->actingAs($owner);

        $this->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('Calendar &amp; Integrations', false);

        Livewire::test(CalendarIntegrations::class)
            ->set('icalFeedUrl', 'https://calendar.example.test/feed.ics')
            ->call('saveIcalFeed')
            ->assertHasNoErrors();

        $scheduler = app(BuiltinClinicSchedulerConnector::class);
        $availability = $scheduler->checkAvailability($business, $tomorrow->toDateString());

        $this->assertNotContains('10:30', $availability->data['available_slots']);
        $this->assertContains('11:30', $availability->data['available_slots']);

        $attempt = $scheduler->createManualBooking($business, [
            'patient_name' => 'Kiran',
            'patient_phone' => '+15552223333',
            'service_name' => 'Haircut',
            'scheduled_date' => $tomorrow->toDateString(),
            'scheduled_time' => '10:45',
        ]);

        $this->assertFalse($attempt->succeeded);
        $this->assertTrue((bool) ($attempt->data['conflict'] ?? false));
    }

    public function test_google_calendar_oauth_freebusy_blocks_slots_and_syncs_confirmed_or_cancelled_events(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $business = Business::factory()->create(['name' => 'Apex Realty', 'timezone' => 'UTC']);
        $template = AgentTemplate::query()->where('slug', 'property-lead-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'config' => array_merge($template->default_config, [
                'permitted_actions' => [
                    'answer_approved_faqs' => true,
                    'collect_booking_request' => true,
                    'require_staff_approval_for_confirmations' => false,
                ],
            ]),
        ]);

        BusinessIntegration::query()->create([
            'business_id' => $business->id,
            'provider' => ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR,
            'name' => 'Google Calendar',
            'credentials' => [
                'access_token' => 'ya29.valid-test-token',
                'refresh_token' => '1//refresh-test',
                'expires_at' => now()->addHour()->toIso8601String(),
            ],
            'settings' => [
                'calendar_id' => 'primary',
                'calendar_summary' => 'Apex Calendar',
            ],
            'status' => IntegrationStatus::Connected,
        ]);

        $tomorrow = now()->addDay()->toDateString();

        Http::fake([
            'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response([
                'calendars' => [
                    'primary' => [
                        'busy' => [[
                            'start' => "{$tomorrow}T09:30:00Z",
                            'end' => "{$tomorrow}T10:00:00Z",
                        ]],
                    ],
                ],
            ], 200),
            'https://www.googleapis.com/calendar/v3/calendars/primary/events' => Http::response([
                'id' => 'gcal_evt_789',
            ], 200),
            'https://www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response('', 204),
        ]);

        $scheduler = app(BuiltinClinicSchedulerConnector::class);

        // 09:30 busy on Google Calendar -> rejected
        $blocked = $scheduler->createBooking($business, $agent, [
            'patient_name' => 'Rohan',
            'patient_phone' => '+15559990001',
            'service_name' => 'Site Visit',
            'scheduled_date' => $tomorrow,
            'scheduled_time' => '09:30',
        ]);
        $this->assertFalse($blocked->succeeded);

        // 11:30 open -> creates appointment + pushes event to Google Calendar
        $created = $scheduler->createBooking($business, $agent, [
            'patient_name' => 'Rohan',
            'patient_phone' => '+15559990001',
            'service_name' => 'Site Visit',
            'scheduled_date' => $tomorrow,
            'scheduled_time' => '11:30',
        ]);
        $this->assertTrue($created->succeeded);

        $appointment = Appointment::query()->where('reference_code', $created->externalRef)->firstOrFail();
        $this->assertSame('gcal_evt_789', $appointment->external_event_id);

        // Cancelling deletes synced Google event
        app(WebsiteIntegrationService::class)->updateAppointmentStatus($business, $appointment->id, AppointmentStatus::Cancelled);

        $this->assertNull($appointment->fresh()->external_event_id);
        Http::assertSent(fn (Request $req): bool => $req->method() === 'DELETE'
            && str_contains($req->url(), 'events/gcal_evt_789'));
    }

    public function test_full_day_google_calendar_block_stops_all_bookings_that_day_while_hospital_capacity_allows_multiple_per_slot(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $hospital = Business::factory()->create([
            'name' => 'City Multi-Specialty Hospital',
            'industry' => 'Healthcare & Clinics',
            'timezone' => 'UTC',
            'settings' => [
                'slot_capacity' => 5,
            ],
        ]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $hospital->id,
            'agent_template_id' => $template->id,
        ]);

        $blockedDate = now()->addDays(2);
        $openDate = now()->addDays(3);
        $blockedIcal = $blockedDate->format('Ymd');
        $nextDayIcal = $blockedDate->copy()->addDay()->format('Ymd');
        $openIcal = $openDate->format('Ymd');

        // Full-day Busy block on blockedDate, plus a "Free" (TRANSP:TRANSPARENT) note on openDate
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'BEGIN:VEVENT',
            "DTSTART;VALUE=DATE:{$blockedIcal}",
            "DTEND;VALUE=DATE:{$nextDayIcal}",
            'SUMMARY:Hospital Closed / Holiday',
            'END:VEVENT',
            'BEGIN:VEVENT',
            "DTSTART;VALUE=DATE:{$openIcal}",
            'TRANSP:TRANSPARENT',
            'SUMMARY:Dr. Rao On Duty (Free Note)',
            'END:VEVENT',
            'END:VCALENDAR',
        ]);

        BusinessIntegration::query()->create([
            'business_id' => $hospital->id,
            'provider' => ExternalCalendarService::PROVIDER_ICAL_FEED,
            'name' => 'External Calendar Feed',
            'settings' => ['ical_url' => 'https://calendar.example.test/hospital.ics'],
            'status' => IntegrationStatus::Connected,
        ]);

        Http::fake([
            'https://calendar.example.test/hospital.ics' => Http::response($ics, 200),
        ]);

        $scheduler = app(BuiltinClinicSchedulerConnector::class);

        // Full-day busy block leaves 0 slots and blocks booking on blockedDate
        $blockedAvail = $scheduler->checkAvailability($hospital, $blockedDate->toDateString());
        $this->assertSame([], $blockedAvail->data['available_slots']);
        $blockedAttempt = $scheduler->createBooking($hospital, $agent, [
            'patient_name' => 'Patient One',
            'patient_phone' => '+15550001',
            'service_name' => 'OPD',
            'scheduled_date' => $blockedDate->toDateString(),
            'scheduled_time' => '10:30',
        ]);
        $this->assertFalse($blockedAttempt->succeeded);

        // On openDate, TRANSP:TRANSPARENT does not block, and capacity=5 allows 5 bookings at 10:30, blocking the 6th
        for ($i = 1; $i <= 5; $i++) {
            $ok = $scheduler->createBooking($hospital, $agent, [
                'patient_name' => "Patient {$i}",
                'patient_phone' => "+1555000{$i}",
                'service_name' => 'OPD',
                'scheduled_date' => $openDate->toDateString(),
                'scheduled_time' => '10:30',
            ]);
            $this->assertTrue($ok->succeeded);
        }

        $sixth = $scheduler->createBooking($hospital, $agent, [
            'patient_name' => 'Patient 6',
            'patient_phone' => '+15550006',
            'service_name' => 'OPD',
            'scheduled_date' => $openDate->toDateString(),
            'scheduled_time' => '10:30',
        ]);
        $this->assertFalse($sixth->succeeded);
    }

    public function test_workspace_can_configure_google_oauth_credentials_in_ui_and_complete_connect_disconnect_without_env(): void
    {
        config([
            'services.google_calendar.client_id' => '',
            'services.google_calendar.client_secret' => '',
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create(['name' => 'UI OAuth Studio', 'timezone' => 'UTC']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        // Without credentials in .env or DB, UI shows a clean setup button instead of dead-end message.
        $this->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('Set Up Google OAuth')
            ->assertDontSee('not enabled on this server yet');

        Livewire::test(CalendarIntegrations::class)
            ->set('googleClientId', 'ws-client-id-123.apps.googleusercontent.com')
            ->set('googleClientSecret', 'GOCSPX-ws-secret-456')
            ->call('saveGoogleOAuthApp')
            ->assertHasNoErrors();

        $this->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('Connect Google Calendar');

        // Redirect initiates OAuth using workspace DB credentials
        $redirectResponse = $this->get(route('integrations.google.connect'));
        $redirectResponse->assertRedirect();
        $location = (string) $redirectResponse->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('ws-client-id-123.apps.googleusercontent.com', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $queryParams);
        $state = (string) ($queryParams['state'] ?? '');
        $this->assertNotSame('', $state);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.ui-oauth-token',
                'refresh_token' => '1//ui-refresh-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/calendar/v3/calendars/primary' => Http::response([
                'summary' => 'Studio Primary Calendar',
            ], 200),
        ]);

        $callbackResponse = $this->get(route('integrations.google.callback', [
            'state' => $state,
            'code' => 'auth-code-xyz',
        ]));

        $callbackResponse->assertRedirect(route('calendar.index'));

        $integration = $business->businessIntegrations()
            ->where('provider', ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR)
            ->firstOrFail();

        $this->assertSame(IntegrationStatus::Connected, $integration->status);
        $this->assertSame('Studio Primary Calendar', data_get($integration->settings, 'calendar_summary'));
        $this->assertSame('ws-client-id-123.apps.googleusercontent.com', data_get($integration->credentials, 'oauth_client_id'));
        $this->assertSame('ya29.ui-oauth-token', data_get($integration->credentials, 'access_token'));

        // Disconnecting preserves workspace OAuth app credentials while removing user tokens
        Livewire::test(CalendarIntegrations::class)
            ->call('disconnectCalendar', ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR)
            ->assertHasNoErrors();

        $afterDisconnect = $integration->fresh();
        $this->assertNotNull($afterDisconnect);
        $this->assertSame(IntegrationStatus::Disconnected, $afterDisconnect->status);
        $this->assertNull(data_get($afterDisconnect->credentials, 'access_token'));
        $this->assertSame('ws-client-id-123.apps.googleusercontent.com', data_get($afterDisconnect->credentials, 'oauth_client_id'));
    }

    public function test_super_admin_can_configure_platform_google_oauth_credentials_in_ui_for_all_workspaces(): void
    {
        config([
            'services.google_calendar.client_id' => '',
            'services.google_calendar.client_secret' => '',
        ]);

        $admin = User::factory()->create(['is_super_admin' => true]);
        $clientOwner = User::factory()->create();
        $business = Business::factory()->create(['name' => 'Client Dental', 'timezone' => 'UTC']);
        $business->users()->attach($clientOwner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($admin);

        Livewire::test(PlatformOverview::class)
            ->call('setTab', 'settings')
            ->set('googleClientId', 'platform-client-999.apps.googleusercontent.com')
            ->set('googleClientSecret', 'GOCSPX-platform-secret-999')
            ->call('saveGoogleOAuthSettings')
            ->assertHasNoErrors();

        $this->assertSame(
            'platform-client-999.apps.googleusercontent.com',
            PlatformSetting::getValue(ExternalCalendarService::SETTING_GOOGLE_CLIENT_ID)
        );
        $this->assertSame(
            'GOCSPX-platform-secret-999',
            PlatformSetting::getValue(ExternalCalendarService::SETTING_GOOGLE_CLIENT_SECRET)
        );

        // Client workspace now sees 1-click Google Calendar connect enabled without entering credentials
        $this->actingAs($clientOwner);
        $this->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('Connect Google Calendar');
    }
}
