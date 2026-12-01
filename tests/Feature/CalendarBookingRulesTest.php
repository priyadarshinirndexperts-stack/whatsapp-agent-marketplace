<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Integrations\Connectors\BuiltinClinicSchedulerConnector;
use App\Domains\Integrations\DTOs\ActionResult;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Jobs\ProcessWhatsAppWebhookJob;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Integrations\CalendarIntegrations;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The suite clock is Monday 2026-11-30 08:00 UTC.
 */
class CalendarBookingRulesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private InstalledAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create(['industry' => 'Healthcare & Clinics', 'timezone' => 'UTC']);
        $this->agent = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
        ]);
    }

    public function test_the_agent_cannot_book_closed_days_odd_times_or_dates_far_ahead(): void
    {
        $this->assertRefused($this->book('2026-12-06', '10:00'), 'We are closed on Sundays');
        $this->assertRefused($this->book('2026-12-01', '03:00'), 'not a bookable time');
        $this->assertRefused($this->book('2026-12-01', '20:00'), 'not a bookable time');
        $this->assertRefused($this->book('2026-12-01', '10:15'), 'not a bookable time');
        $this->assertRefused($this->book('2099-06-01', '10:00'), 'up to 90 days ahead');
        $this->assertSame(0, Appointment::query()->count());

        $this->assertTrue($this->book('2026-12-01', '10:00', ['duration_minutes' => 180])->succeeded);
        $this->assertSame(30, (int) Appointment::query()->sole()->duration_minutes);

        $sunday = $this->scheduler()->checkAvailability($this->business, '2026-12-06');
        $this->assertSame([], $sunday->data['available_slots']);
        $this->assertStringContainsString('The next open day is Monday, 2026-12-07', $sunday->message);
    }

    public function test_staff_can_still_record_a_walk_in_outside_booking_hours(): void
    {
        $result = $this->scheduler()->createManualBooking($this->business, [
            'patient_name' => 'Walk In',
            'patient_phone' => '+15550000009',
            'service_name' => 'Emergency visit',
            'scheduled_date' => '2026-12-06',
            'scheduled_time' => '19:15',
        ]);

        $this->assertTrue($result->succeeded);
    }

    public function test_a_weekly_calendar_event_blocks_every_week_except_excluded_and_moved_dates(): void
    {
        $this->connectIcal();

        Http::fake(['https://calendar.example.test/clinic.ics' => Http::response($this->ics([
            'UID:lunch',
            'DTSTART:20261103T130000Z',
            'DURATION:PT1H',
            'RRULE:FREQ=WEEKLY;BYDAY=TU',
            'EXDATE:20261208T130000Z',
            'BEGIN:VALARM',
            'DURATION:PT5M',
            'END:VALARM',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:lunch',
            'RECURRENCE-ID:20261215T130000Z',
            'DTSTART:20261215T150000Z',
            'DTEND:20261215T160000Z',
        ]))]);

        $openOn = fn (string $date): array => $this->scheduler()->checkAvailability($this->business, $date)->data['available_slots'];

        $this->assertNotContains('13:00', $openOn('2026-12-01'));
        $this->assertNotContains('13:30', $openOn('2026-12-01'));
        $this->assertContains('13:00', $openOn('2026-12-08'));
        $this->assertContains('13:00', $openOn('2026-12-15'));
        $this->assertNotContains('15:00', $openOn('2026-12-15'));
    }

    public function test_an_unreadable_feed_never_counts_as_free_time(): void
    {
        $this->connectIcal();
        Http::fake(['https://calendar.example.test/clinic.ics' => Http::response('Service unavailable', 503)]);

        $availability = $this->scheduler()->checkAvailability($this->business, '2026-12-01');
        $this->assertFalse($availability->succeeded);
        $this->assertTrue($availability->data['needs_staff']);

        $this->assertFalse($this->book('2026-12-01', '10:00')->succeeded);
        $this->assertSame(0, Appointment::query()->count());

        $walkIn = $this->scheduler()->createManualBooking($this->business, [
            'patient_name' => 'Walk In',
            'patient_phone' => '+15550000009',
            'service_name' => 'Checkup',
            'scheduled_date' => '2026-12-01',
            'scheduled_time' => '10:00',
        ]);
        $this->assertTrue($walkIn->succeeded);
        $this->assertStringContainsString('could not be read', $walkIn->message);
    }

    public function test_the_agent_hands_over_to_staff_when_google_calendar_fails(): void
    {
        config(['ai.driver' => 'mock']);
        $this->connectGoogle();
        Http::fake(['https://www.googleapis.com/calendar/v3/freeBusy' => Http::response(['error' => 'backend'], 500)]);

        $turn = app(AgentOrchestrator::class)->handleTurn(
            $this->agent,
            'sess-outage',
            'Book Dental Checkup on 2026-12-01 at 10:30 AM, my name is Riya Sharma',
            contactPhone: '+15551234567',
        );

        $this->assertTrue($turn->escalated);
        $this->assertSame(TaskRunStatus::Escalated, $turn->taskStatus);
        $this->assertStringContainsString("couldn't confirm that time", $turn->replyText);
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_google_errors_for_the_selected_calendar_are_not_treated_as_free(): void
    {
        $this->connectGoogle('clinic.bookings@group.calendar.google.com');
        Http::fake(['https://www.googleapis.com/calendar/v3/freeBusy' => Http::response([
            'calendars' => ['clinic.bookings@group.calendar.google.com' => ['errors' => [['reason' => 'notFound']], 'busy' => []]],
        ])]);

        $this->assertTrue($this->scheduler()->checkAvailability($this->business, '2026-12-01')->data['needs_staff']);
    }

    public function test_owner_picks_the_google_calendar_that_holds_bookings(): void
    {
        $this->connectGoogle();
        $calendarId = 'clinic.bookings@group.calendar.google.com';

        Http::fake([
            'https://www.googleapis.com/calendar/v3/users/me/calendarList*' => Http::response(['items' => [
                ['id' => 'owner@example.test', 'summary' => 'Owner'],
                ['id' => $calendarId, 'summary' => 'Clinic Bookings'],
            ]]),
            'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response([
                'calendars' => [$calendarId => ['busy' => [['start' => '2026-12-01T10:00:00Z', 'end' => '2026-12-01T10:30:00Z']]]],
            ]),
        ]);

        Livewire::actingAs($this->member(BusinessRole::Owner))->test(CalendarIntegrations::class)
            ->call('loadGoogleCalendars')
            ->assertSee('Clinic Bookings')
            ->set('selectedGoogleCalendar', 'someone-else@example.test')
            ->call('saveGoogleCalendarSelection')
            ->assertSee('Choose one of the calendars')
            ->set('selectedGoogleCalendar', $calendarId)
            ->call('saveGoogleCalendarSelection')
            ->assertSee('Bookings now use the');

        $slots = $this->scheduler()->checkAvailability($this->business, '2026-12-01')->data['available_slots'];
        $this->assertNotContains('10:00', $slots);
        $this->assertContains('10:30', $slots);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/freeBusy')
            && $request['items'][0]['id'] === $calendarId);
    }

    public function test_a_second_ai_call_that_fails_still_replies_with_the_open_times(): void
    {
        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => json_encode([
                'reply_text' => 'Checking.',
                'tool_call' => ['name' => 'check_availability', 'arguments' => ['scheduled_date' => '2026-12-01']],
            ])]]]])
            ->push('upstream timeout', 504)]);

        $turn = app(AgentOrchestrator::class)->handleTurn($this->agent, 'sess-follow-up', 'What is free tomorrow?');

        $this->assertStringStartsWith('Available slots on 2026-12-01: 09:00', $turn->replyText);
        $this->assertFalse($turn->escalated);
    }

    public function test_each_phone_number_in_a_batched_webhook_is_routed_to_its_own_workspace(): void
    {
        Event::fake([WhatsAppMessageReceived::class]);

        $first = WhatsAppAccount::factory()->create(['phone_number_id' => '111']);
        $second = WhatsAppAccount::factory()->create(['phone_number_id' => '222']);
        $change = fn (string $phoneNumberId, string $id): array => ['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => $phoneNumberId],
            'messages' => [['from' => '15550001', 'id' => $id, 'type' => 'text', 'text' => ['body' => 'Hi']]],
        ]];

        $event = WhatsAppWebhookEvent::factory()->create([
            'whatsapp_account_id' => $first->id,
            'payload' => ['entry' => [['changes' => [$change('111', 'a'), $change('222', 'b'), $change('999', 'c')]]]],
        ]);

        (new ProcessWhatsAppWebhookJob($event))->handle();

        $routed = Event::dispatched(WhatsAppMessageReceived::class)
            ->map(fn (array $arguments): ?int => $arguments[0]->whatsappAccount?->id)
            ->all();

        $this->assertSame([$first->id, $second->id, null], $routed);
    }

    public function test_the_apps_own_google_events_do_not_use_up_shared_slot_capacity(): void
    {
        $this->business->update(['settings' => ['slot_capacity' => 3]]);
        $this->agent->update(['config' => ['permitted_actions' => ['require_staff_approval_for_confirmations' => false]]]);
        $this->connectGoogle();

        $created = [];

        Http::fake(function (Request $request) use (&$created) {
            if (str_contains($request->url(), '/freeBusy')) {
                return Http::response(['calendars' => ['primary' => ['busy' => []]]]);
            }

            if ($request->method() === 'POST') {
                $created[] = ['id' => 'evt'.count($created), 'start' => $request['start'], 'end' => $request['end']];

                return Http::response(end($created));
            }

            return Http::response(['items' => $created]);
        });

        foreach (range(1, 3) as $booking) {
            $this->assertTrue($this->book('2026-12-01', '10:00')->succeeded, "Booking {$booking} of 3");
        }

        $this->assertCount(3, $created);
        $this->assertFalse($this->book('2026-12-01', '10:00')->succeeded);
    }

    public function test_outside_or_moved_events_still_block_a_day_that_has_synced_bookings(): void
    {
        $this->business->update(['settings' => ['slot_capacity' => 3]]);
        $this->connectGoogle();
        $this->syncedAppointment('ours', '10:00');
        $this->syncedAppointment('moved', '11:00');

        $event = fn (string $id, string $start, string $end, array $extra = []): array => [
            'id' => $id,
            'start' => ['dateTime' => "2026-12-01T{$start}:00Z"],
            'end' => ['dateTime' => "2026-12-01T{$end}:00Z"],
            ...$extra,
        ];

        Http::fake(['https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['items' => [
            $event('ours', '10:00', '10:30'),
            $event('moved', '12:00', '12:30'),
            $event('doctor-away', '14:00', '15:00'),
            $event('reminder', '16:00', '16:30', ['transparency' => 'transparent']),
        ]])]);

        $slots = $this->scheduler()->checkAvailability($this->business, '2026-12-01')->data['available_slots'];

        $this->assertContains('10:00', $slots);
        $this->assertNotContains('12:00', $slots);
        $this->assertNotContains('14:30', $slots);
        $this->assertContains('16:00', $slots);
    }

    public function test_an_ical_copy_of_the_apps_own_google_event_does_not_block_the_slot(): void
    {
        $this->business->update(['settings' => ['slot_capacity' => 2]]);
        $this->connectIcal();
        $this->syncedAppointment('ours', '10:00');

        Http::fake(['https://calendar.example.test/clinic.ics' => Http::response($this->ics([
            'UID:ours@google.com',
            'DTSTART:20261201T100000Z',
            'DTEND:20261201T103000Z',
        ]))]);

        $this->assertContains('10:00', $this->scheduler()->checkAvailability($this->business, '2026-12-01')->data['available_slots']);
    }

    private function syncedAppointment(string $eventId, string $time): void
    {
        Appointment::query()->create([
            'business_id' => $this->business->id,
            'reference_code' => 'APT-'.strtoupper($eventId),
            'patient_name' => 'Riya',
            'patient_phone' => '+15551234567',
            'service_name' => 'Checkup',
            'scheduled_date' => '2026-12-01',
            'scheduled_time' => $time,
            'duration_minutes' => 30,
            'status' => AppointmentStatus::Confirmed,
            'external_event_id' => $eventId,
        ]);
    }

    private function scheduler(): BuiltinClinicSchedulerConnector
    {
        return app(BuiltinClinicSchedulerConnector::class);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function book(string $date, string $time, array $extra = []): ActionResult
    {
        return $this->scheduler()->createBooking($this->business, $this->agent, [
            'patient_name' => 'Riya',
            'patient_phone' => '+15551234567',
            'service_name' => 'Checkup',
            'scheduled_date' => $date,
            'scheduled_time' => $time,
            ...$extra,
        ]);
    }

    private function assertRefused(ActionResult $result, string $reason): void
    {
        $this->assertFalse($result->succeeded);
        $this->assertStringContainsString($reason, $result->message);
    }

    private function member(BusinessRole $role): User
    {
        $user = User::factory()->create();
        $this->business->users()->attach($user->id, ['role' => $role->value]);

        return $user;
    }

    private function connectIcal(): void
    {
        BusinessIntegration::query()->create([
            'business_id' => $this->business->id,
            'provider' => ExternalCalendarService::PROVIDER_ICAL_FEED,
            'name' => 'External Calendar Feed',
            'settings' => ['ical_url' => 'https://calendar.example.test/clinic.ics'],
            'status' => IntegrationStatus::Connected,
        ]);
    }

    private function connectGoogle(string $calendarId = 'primary'): void
    {
        BusinessIntegration::query()->create([
            'business_id' => $this->business->id,
            'provider' => ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR,
            'name' => 'Google Calendar',
            'credentials' => ['access_token' => 'test-token', 'expires_at' => now()->addHour()->toIso8601String()],
            'settings' => ['calendar_id' => $calendarId],
            'status' => IntegrationStatus::Connected,
        ]);
    }

    /**
     * @param  array<int, string>  $eventLines
     */
    private function ics(array $eventLines): string
    {
        return implode("\r\n", ['BEGIN:VCALENDAR', 'BEGIN:VEVENT', ...$eventLines, 'END:VEVENT', 'END:VCALENDAR']);
    }
}
