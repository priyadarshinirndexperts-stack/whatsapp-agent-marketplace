<?php

namespace Tests\Feature;

use App\Domains\Integrations\Connectors\BuiltinClinicSchedulerConnector;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Domains\Integrations\Services\BookingRules;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Enums\BusinessRole;
use App\Livewire\Integrations\CalendarIntegrations;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The suite clock is Monday 2026-11-30 08:00 UTC.
 */
class BookingHoursFromDataTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private InstalledAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        // Exercise the real rules rather than the fixed test hours.
        $this->app->bind(BookingRules::class, BookingRules::class);
        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        $this->business = Business::factory()->create(['industry' => 'Healthcare & Clinics', 'timezone' => 'UTC']);
        $this->agent = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
        ]);
    }

    public function test_slots_follow_the_hours_stated_in_approved_data_and_are_read_once(): void
    {
        $this->connectCalendar();
        $this->knowledge('Clinic timings', 'Open Monday to Friday 10:00 to 13:00 and Saturday 10:00 to 11:00. Visits take 60 minutes.');
        $this->modelReads(['status' => 'found', 'days' => ['monday' => ['10:00', '13:00'], 'tuesday' => ['10:00', '13:00'], 'saturday' => ['10:00', '11:00']], 'appointment_minutes' => 60, 'entry_ids' => [1]]);

        $this->assertSame(['10:00', '11:00', '12:00'], $this->slots('2026-12-01'));
        $this->assertSame(['10:00'], $this->slots('2026-12-05'));
        $this->assertSame([], $this->slots('2026-12-06'));
        $this->assertTrue($this->book('2026-12-01', '11:00'));
        $this->assertFalse($this->book('2026-12-01', '16:00'));

        $this->assertCount(1, Http::recorded(fn ($request): bool => str_contains($request->url(), 'llm.example')));
    }

    public function test_hours_are_read_again_when_the_approved_data_changes(): void
    {
        $this->connectCalendar();
        $source = $this->knowledge('Clinic timings', 'Open Tuesday 10:00 to 11:00.');
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push($this->reply(['status' => 'found', 'days' => ['tuesday' => ['10:00', '11:00']]]))
            ->push($this->reply(['status' => 'found', 'days' => ['tuesday' => ['14:00', '15:00']]]))]);

        $this->assertSame(['10:00', '10:30'], $this->slots('2026-12-01'));

        KnowledgeVersion::factory()->create(['knowledge_source_id' => $source->id, 'version' => 2, 'content' => 'Open Tuesday 14:00 to 15:00.']);
        $this->business->refresh();

        $this->assertSame(['14:00', '14:30'], $this->slots('2026-12-01'));
    }

    public function test_staff_confirm_when_no_hours_are_stated(): void
    {
        Http::fake();
        $this->connectCalendar();
        $this->knowledge('About us', 'We are a friendly family clinic.');

        $this->assertNeedsStaff('Opening hours are not clearly stated');
        Http::assertNothingSent();
    }

    public function test_staff_confirm_when_entries_disagree_or_the_model_invents_nothing_usable(): void
    {
        $this->connectCalendar();
        $this->knowledge('Timings', 'Open Monday 9:00 to 17:00.');
        $this->modelReads(['status' => 'conflict', 'days' => []]);

        $this->assertNeedsStaff('Opening hours are not clearly stated');
        $this->assertSame(BookingRules::CONFLICT, app(BookingRules::class)->status($this->business->fresh())['state']);
    }

    public function test_an_ai_failure_is_not_remembered_as_missing_hours(): void
    {
        $this->connectCalendar();
        $this->knowledge('Timings', 'Open Tuesday 10:00 to 11:00.');
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push('busy', 429)
            ->push($this->reply(['status' => 'found', 'days' => ['tuesday' => ['10:00', '11:00']]]))]);

        $this->assertSame(BookingRules::UNREADABLE, app(BookingRules::class)->status($this->business)['state']);
        $this->assertSame(['10:00', '10:30'], $this->slots('2026-12-01'));
    }

    public function test_staff_confirm_when_no_calendar_is_connected(): void
    {
        $this->knowledge('Timings', 'Open Tuesday 10:00 to 11:00.');
        $this->modelReads(['status' => 'found', 'days' => ['tuesday' => ['10:00', '11:00']]]);

        $this->assertNeedsStaff('No calendar is connected');
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_the_calendar_page_shows_the_hours_found_instead_of_a_form(): void
    {
        $this->connectCalendar();
        $this->knowledge('Clinic timings', 'Open Tuesday 10:00 to 11:00.');
        $this->modelReads(['status' => 'found', 'days' => ['tuesday' => ['10:00', '11:00']], 'entry_ids' => [1]]);

        $owner = User::factory()->create();
        $this->business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        Livewire::actingAs($owner)->test(CalendarIntegrations::class)
            ->assertSee('Your agent can book appointments')
            ->assertSee('Tue 10:00-11:00')
            ->assertSee('from Clinic timings')
            ->assertDontSee('Save booking hours');
    }

    public function test_the_workspace_time_zone_is_taken_from_the_calendar_feed(): void
    {
        Http::fake(['https://calendar.example.test/clinic.ics' => Http::response("BEGIN:VCALENDAR\r\nX-WR-TIMEZONE:Asia/Kolkata\r\nEND:VCALENDAR")]);
        $owner = User::factory()->create();
        $this->business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        Livewire::actingAs($owner)->test(CalendarIntegrations::class)
            ->set('icalFeedUrl', 'https://calendar.example.test/clinic.ics')
            ->call('saveIcalFeed')
            ->assertHasNoErrors();

        $this->assertSame('Asia/Kolkata', $this->business->fresh()->timezone);
    }

    private function knowledge(string $title, string $content): KnowledgeSource
    {
        $source = KnowledgeSource::factory()->create(['business_id' => $this->business->id, 'title' => $title, 'type' => KnowledgeSourceType::Policy]);
        KnowledgeVersion::factory()->create(['knowledge_source_id' => $source->id, 'version' => 1, 'content' => $content]);

        return $source;
    }

    private function connectCalendar(): void
    {
        BusinessIntegration::query()->create([
            'business_id' => $this->business->id,
            'provider' => ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR,
            'name' => 'Google Calendar',
            'credentials' => ['access_token' => 'test-token', 'expires_at' => now()->addHour()->toIso8601String()],
            'settings' => ['calendar_id' => 'primary'],
            'status' => IntegrationStatus::Connected,
        ]);
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function modelReads(array $answer): void
    {
        Http::fake([
            'https://llm.example/v1/chat/completions' => Http::response($this->reply($answer)),
            'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
            'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'evt', 'items' => []]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function reply(array $answer): array
    {
        Http::fake(['https://www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]])]);

        return ['choices' => [['message' => ['content' => json_encode($answer)]]]];
    }

    /**
     * @return array<int, string>
     */
    private function slots(string $date): array
    {
        return app(BuiltinClinicSchedulerConnector::class)->checkAvailability($this->business, $date)->data['available_slots'];
    }

    private function book(string $date, string $time): bool
    {
        return app(BuiltinClinicSchedulerConnector::class)->createBooking($this->business, $this->agent, [
            'patient_name' => 'Riya',
            'patient_phone' => '+15551234567',
            'service_name' => 'Checkup',
            'scheduled_date' => $date,
            'scheduled_time' => $time,
        ])->succeeded;
    }

    private function assertNeedsStaff(string $reason): void
    {
        $result = app(BuiltinClinicSchedulerConnector::class)->checkAvailability($this->business, '2026-12-01');

        $this->assertTrue($result->data['needs_staff'] ?? false);
        $this->assertStringContainsString($reason, $result->message);
        $this->assertFalse($this->book('2026-12-01', '10:00'));
    }
}
