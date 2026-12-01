<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\DTOs\AgentTurnResult;
use App\Domains\AgentRuntime\Models\AgentTaskStep;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * The suite clock is Monday 2026-11-30 08:00 UTC.
 */
class AgentToolLoopTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = '+15551234567';

    private Business $business;

    private InstalledAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        $this->business = Business::factory()->create(['industry' => 'Healthcare & Clinics', 'timezone' => 'UTC']);
        $this->agent = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
            'config' => ['permitted_actions' => ['require_staff_approval_for_confirmations' => false]],
        ]);
    }

    public function test_the_agent_chains_several_tools_before_booking(): void
    {
        $source = KnowledgeSource::factory()->create(['business_id' => $this->business->id, 'title' => 'Cleaning price']);
        KnowledgeVersion::factory()->create(['knowledge_source_id' => $source->id, 'version' => 1, 'content' => 'Cleaning costs 1500.']);
        $this->agent->knowledgeSources()->attach($source->id);

        $this->modelDecides(
            $this->tool('search_knowledge', ['query' => 'cleaning price']),
            $this->tool('check_availability', ['scheduled_date' => '2026-12-01']),
            $this->tool('create_booking', ['patient_name' => 'Riya', 'service_name' => 'Cleaning', 'scheduled_date' => '2026-12-01', 'scheduled_time' => '10:00']),
        );

        $turn = $this->say('Book a cleaning tomorrow at 10, I am Riya. What does it cost?');

        $this->assertStringContainsString('confirmed for 2026-12-01 at 10:00', $turn->replyText);
        $this->assertSame(['search_knowledge', 'check_availability', 'create_booking'], AgentTaskStep::query()->orderBy('id')->pluck('step_key')->all());
        $this->assertSame(['Cleaning price'], $turn->knowledgeTitlesUsed);
        Http::assertSentCount(3);

        $lastRequest = Http::recorded()->last()[0];
        $conversation = collect($lastRequest['messages'])->pluck('content')->implode("\n");
        $this->assertStringContainsString('Cleaning costs 1500.', $conversation);
        $this->assertStringContainsString('Available slots on 2026-12-01', $conversation);
    }

    public function test_the_agent_stops_repeating_itself_and_at_the_step_limit(): void
    {
        $this->modelDecides(
            $this->tool('check_availability', ['scheduled_date' => '2026-12-01']),
            $this->tool('check_availability', ['scheduled_date' => '2026-12-01']),
        );

        $repeated = $this->say('What is free tomorrow?');

        $this->assertStringStartsWith('Available slots on 2026-12-01', $repeated->replyText);
        Http::assertSentCount(2);
    }

    public function test_a_loop_with_nothing_to_tell_the_customer_hands_over_after_five_steps(): void
    {
        $this->modelDecides(...array_map(
            fn (int $step): array => $this->tool('save_customer_details', ['requirement' => "note {$step}"]),
            range(1, 6),
        ));

        $turn = $this->say('Hello');

        $this->assertTrue($turn->escalated);
        Http::assertSentCount(5);
    }

    public function test_a_customer_can_reschedule_their_own_booking(): void
    {
        $booking = $this->booking('APT-MINE01', self::CUSTOMER, '10:00');
        $this->modelDecides($this->tool('reschedule_booking', ['reference_code' => 'APT-MINE01', 'scheduled_date' => '2026-12-02', 'scheduled_time' => '11:30']));

        $turn = $this->say('Move my appointment to Wednesday 11:30');

        $this->assertStringContainsString('moved to 2026-12-02 at 11:30 and confirmed', $turn->replyText);
        $this->assertSame('2026-12-02', $booking->fresh()->scheduled_date->toDateString());
        $this->assertSame('11:30', $booking->fresh()->scheduled_time);
        Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'APT-MINE01'));
    }

    public function test_rescheduling_to_a_taken_or_closed_slot_leaves_the_booking_unchanged(): void
    {
        $booking = $this->booking('APT-MINE01', self::CUSTOMER, '10:00');
        $this->booking('APT-OTHER1', '+15559999999', '11:00');
        $this->modelDecides(
            $this->tool('reschedule_booking', ['reference_code' => 'APT-MINE01', 'scheduled_date' => '2026-12-01', 'scheduled_time' => '11:00']),
            $this->tool('reschedule_booking', ['reference_code' => 'APT-MINE01', 'scheduled_date' => '2026-12-06', 'scheduled_time' => '10:00']),
        );

        $this->assertStringContainsString('your booking is unchanged', $this->say('Move it to 11')->replyText);
        $this->assertStringContainsString('closed on Sundays', $this->say('Then Sunday')->replyText);
        $this->assertSame('10:00', $booking->fresh()->scheduled_time);
    }

    public function test_rescheduling_needing_approval_asks_staff_again(): void
    {
        $this->agent->update(['config' => ['permitted_actions' => ['require_staff_approval_for_confirmations' => true]]]);
        $booking = $this->booking('APT-MINE01', self::CUSTOMER, '10:00');
        $this->modelDecides($this->tool('reschedule_booking', ['scheduled_date' => '2026-12-02', 'scheduled_time' => '09:30']));

        $this->say('Move my appointment to Wednesday 9:30');

        $this->assertSame(AppointmentStatus::PendingApproval, $booking->fresh()->status);
        $this->assertStringContainsString('2026-12-02 at 09:30', ActionApproval::query()->sole()->summary);
    }

    public function test_a_customer_can_cancel_and_the_waiting_approval_closes(): void
    {
        $booking = $this->booking('APT-MINE01', self::CUSTOMER, '10:00');
        $approval = ActionApproval::factory()->create(['business_id' => $this->business->id, 'appointment_id' => $booking->id]);
        $this->modelDecides($this->tool('cancel_booking', ['reference_code' => 'APT-MINE01']));

        $turn = $this->say('Please cancel my appointment');

        $this->assertStringContainsString('is cancelled', $turn->replyText);
        $this->assertSame(AppointmentStatus::Cancelled, $booking->fresh()->status);
        $this->assertSame(ApprovalStatus::Expired, $approval->fresh()->status);
    }

    public function test_nobody_can_touch_another_customers_booking(): void
    {
        $theirs = $this->booking('APT-OTHER1', '+15559999999', '11:00');
        $this->modelDecides(
            $this->tool('cancel_booking', ['reference_code' => 'APT-OTHER1']),
            $this->tool('reschedule_booking', ['reference_code' => 'APT-OTHER1', 'scheduled_date' => '2026-12-02', 'scheduled_time' => '09:00']),
        );

        $this->assertStringContainsString('could not find', $this->say('Cancel APT-OTHER1')->replyText);
        $this->assertStringContainsString('could not find', $this->say('Move APT-OTHER1')->replyText);
        $this->assertSame(AppointmentStatus::Confirmed, $theirs->fresh()->status);
        $this->assertSame('11:00', $theirs->fresh()->scheduled_time);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'APT-OTHER1'));
    }

    public function test_booking_tools_are_refused_when_booking_is_turned_off(): void
    {
        $this->agent->update(['config' => ['permitted_actions' => ['collect_booking_request' => false]]]);
        $booking = $this->booking('APT-MINE01', self::CUSTOMER, '10:00');
        $this->modelDecides($this->tool('cancel_booking', ['reference_code' => 'APT-MINE01']));

        $this->assertStringContainsString('cannot make bookings here', $this->say('Cancel it')->replyText);
        $this->assertSame(AppointmentStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_a_native_tool_call_rejected_by_the_provider_is_still_run(): void
    {
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push(['error' => [
                'code' => 'tool_use_failed',
                'failed_generation' => json_encode(['name' => 'functions.check_availability', 'arguments' => ['scheduled_date' => '2026-12-01']]),
            ]], 400)
            ->push(['choices' => [['message' => ['content' => json_encode(['reply_text' => '10:00 is free tomorrow.'])]]]])]);

        $turn = $this->say('What is free tomorrow?');

        $this->assertSame('10:00 is free tomorrow.', $turn->replyText);
        $this->assertSame('check_availability', AgentTaskStep::query()->sole()->step_key);
    }

    public function test_a_wrapped_native_tool_call_is_unwrapped(): void
    {
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push(['error' => [
                'code' => 'tool_use_failed',
                'failed_generation' => json_encode(['name' => 'tool_call', 'arguments' => ['name' => 'check_availability', 'arguments' => ['scheduled_date' => '2026-12-01']]]),
            ]], 400)
            ->push(['choices' => [['message' => ['content' => json_encode(['reply_text' => '10:00 is free.'])]]]])]);

        $this->assertSame('10:00 is free.', $this->say('What is free tomorrow?')->replyText);
        $this->assertSame('check_availability', AgentTaskStep::query()->sole()->step_key);
    }

    public function test_a_short_rate_limit_is_waited_out_once(): void
    {
        Sleep::fake();
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push('slow down', 429, ['Retry-After' => '3'])
            ->push(['choices' => [['message' => ['content' => json_encode(['reply_text' => 'Hello.'])]]]])]);

        $this->assertSame('Hello.', $this->say('Hi')->replyText);
        Sleep::assertSleptTimes(1);
    }

    public function test_an_unknown_or_empty_tool_request_does_not_end_the_conversation(): void
    {
        $this->modelDecides(
            $this->tool('look_up_prices', []),
            ['reply_text' => 'Our team can share prices.', 'tool_call' => ['name' => '', 'arguments' => []]],
        );

        $turn = $this->say('Prices?');

        $this->assertSame('Our team can share prices.', $turn->replyText);
        Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'Wednesday 2026-12-02'));
    }

    public function test_the_model_can_ask_for_a_person(): void
    {
        $this->modelDecides($this->tool('handover_to_staff', ['reason' => 'Customer is upset about billing']));

        $turn = $this->say('This bill is wrong');

        $this->assertTrue($turn->escalated);
    }

    private function say(string $message): AgentTurnResult
    {
        return app(AgentOrchestrator::class)->handleTurn($this->agent, 'conv:1', $message, contactPhone: self::CUSTOMER);
    }

    /**
     * @param  array<string, mixed>  ...$decisions
     */
    private function modelDecides(array ...$decisions): void
    {
        $sequence = Http::sequence();

        foreach ($decisions as $decision) {
            $sequence->push(['choices' => [['message' => ['content' => json_encode($decision)]]]]);
        }

        Http::fake(['https://llm.example/v1/chat/completions' => $sequence]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(string $name, array $arguments): array
    {
        return ['reply_text' => '', 'tool_call' => ['name' => $name, 'arguments' => $arguments], 'should_escalate' => false];
    }

    private function booking(string $reference, string $phone, string $time): Appointment
    {
        return Appointment::query()->create([
            'business_id' => $this->business->id,
            'reference_code' => $reference,
            'patient_name' => 'Riya',
            'patient_phone' => $phone,
            'service_name' => 'Checkup',
            'scheduled_date' => '2026-12-01',
            'scheduled_time' => $time,
            'duration_minutes' => 30,
            'status' => AppointmentStatus::Confirmed,
        ]);
    }
}
