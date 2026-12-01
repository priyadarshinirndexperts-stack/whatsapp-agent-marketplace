<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\DTOs\AgentTurnResult;
use App\Domains\AgentRuntime\Models\AgentTaskStep;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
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

    public function test_the_agent_chains_knowledge_and_enquiry_tools_before_replying(): void
    {
        $source = KnowledgeSource::factory()->create(['business_id' => $this->business->id, 'title' => 'Cleaning price']);
        KnowledgeVersion::factory()->create(['knowledge_source_id' => $source->id, 'version' => 1, 'content' => 'Cleaning costs 1500.']);
        $this->agent->knowledgeSources()->attach($source->id);

        $this->modelDecides(
            $this->tool('search_knowledge', ['query' => 'cleaning price']),
            $this->tool('save_customer_details', ['name' => 'Riya', 'requirement' => 'Cleaning callback']),
            ['reply_text' => 'Cleaning costs 1500. I have saved your callback request, Riya.', 'tool_call' => null, 'should_escalate' => false],
        );

        $turn = $this->say('What does cleaning cost? My name is Riya, please call me back.');

        $this->assertStringContainsString('Cleaning costs 1500.', $turn->replyText);
        $this->assertSame(['search_knowledge', 'save_customer_details'], AgentTaskStep::query()->orderBy('id')->pluck('step_key')->all());
        $this->assertSame(['Cleaning price'], $turn->knowledgeTitlesUsed);
        Http::assertSentCount(3);

        $lastRequest = Http::recorded()->last()[0];
        $conversation = collect($lastRequest['messages'])->pluck('content')->implode("\n");
        $this->assertStringContainsString('Cleaning costs 1500.', $conversation);
        $this->assertStringContainsString('saved for the team', $conversation);
    }

    public function test_the_agent_stops_repeating_itself_and_at_the_step_limit(): void
    {
        $this->modelDecides(
            $this->tool('search_knowledge', ['query' => 'hours']),
            $this->tool('search_knowledge', ['query' => 'hours']),
        );

        $repeated = $this->say('What are your hours?');

        $this->assertTrue($repeated->escalated);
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

    public function test_built_in_booking_tools_are_not_available_without_mcp(): void
    {
        $this->modelDecides(
            $this->tool('create_booking', ['patient_name' => 'Riya', 'service_name' => 'Cleaning']),
            ['reply_text' => 'I can answer questions or pass your request to our team.', 'tool_call' => null, 'should_escalate' => false],
        );

        $turn = $this->say('Book Cleaning for me');

        $this->assertSame('I can answer questions or pass your request to our team.', $turn->replyText);
        Http::assertSent(fn (Request $request): bool => str_contains((string) $request['messages'][0]['content'], 'Knowledge Hub FAQ, enquiry intake, and Team Inbox handover assistant'));
    }

    public function test_a_native_tool_call_rejected_by_the_provider_is_still_run(): void
    {
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push(['error' => [
                'code' => 'tool_use_failed',
                'failed_generation' => json_encode(['name' => 'functions.search_knowledge', 'arguments' => ['query' => 'hours']]),
            ]], 400)
            ->push(['choices' => [['message' => ['content' => json_encode(['reply_text' => 'Open Mon-Sat.'])]]]])]);

        $turn = $this->say('What are your hours?');

        $this->assertSame('Open Mon-Sat.', $turn->replyText);
        $this->assertSame('search_knowledge', AgentTaskStep::query()->sole()->step_key);
    }

    public function test_a_wrapped_native_tool_call_is_unwrapped(): void
    {
        Http::fake(['https://llm.example/v1/chat/completions' => Http::sequence()
            ->push(['error' => [
                'code' => 'tool_use_failed',
                'failed_generation' => json_encode(['name' => 'tool_call', 'arguments' => ['name' => 'search_knowledge', 'arguments' => ['query' => 'hours']]]),
            ]], 400)
            ->push(['choices' => [['message' => ['content' => json_encode(['reply_text' => 'Open Mon-Sat.'])]]]])]);

        $this->assertSame('Open Mon-Sat.', $this->say('What are your hours?')->replyText);
        $this->assertSame('search_knowledge', AgentTaskStep::query()->sole()->step_key);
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
}
