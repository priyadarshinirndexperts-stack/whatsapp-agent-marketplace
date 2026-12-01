<?php

namespace App\Domains\AgentRuntime\Services;

use App\Domains\AgentRuntime\DTOs\ToolOutcome;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\AgentRuntime\Models\AgentTaskStep;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Exceptions\McpException;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\KnowledgeHub\Services\KnowledgeRetriever;
use App\Domains\Marketplace\Models\InstalledAgent;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The actions an agent can take. Every action is checked here, whatever the model asks for.
 */
class AgentToolbox
{
    /** Built-in tool names, plus words some models send instead of a tool. A website tool never takes one. */
    private const RESERVED_TOOLS = [
        'search_knowledge', 'check_availability', 'create_booking', 'list_my_bookings', 'reschedule_booking',
        'cancel_booking', 'save_customer_details', 'handover_to_staff', 'none', 'null', 'reply', 'tool_call', 'json',
    ];

    public function __construct(
        private KnowledgeRetriever $knowledgeRetriever,
        private WebsiteActionGate $websiteActions,
        private McpToolRunner $websiteToolRunner,
    ) {}

    /**
     * Website (MCP) tools the business allowed this agent to use, keyed by the name the model sees.
     *
     * @return Collection<string, AgentTool>
     */
    public function websiteTools(InstalledAgent $agent): Collection
    {
        return $this->websiteActions->enabledTools($agent, self::RESERVED_TOOLS);
    }

    /**
     * Run one tool for the customer on this conversation and log it as a task step.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function run(
        string $name,
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
        bool $allowBooking,
        bool $allowFaq,
        ?int $conversationId = null,
    ): ToolOutcome {
        return match ($name) {
            'search_knowledge' => $this->searchKnowledge($arguments, $agent, $taskRun, $allowFaq),
            'save_customer_details' => $this->saveCustomerDetails($arguments, $taskRun, $conversationId),
            'handover_to_staff' => $this->handover($arguments, $taskRun),
            default => $this->websiteTool($name, $arguments, $agent, $taskRun, $contactPhone, $allowBooking),
        };
    }

    /**
     * Use a website tool the business switched on. Reading runs now; a change waits for the customer's YES.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function websiteTool(
        string $name,
        array $arguments,
        InstalledAgent $agent,
        AgentTaskRun $taskRun,
        string $contactPhone,
        bool $allowBooking,
    ): ToolOutcome {
        $tool = $this->websiteTools($agent)->get($name);

        if (! $tool instanceof AgentTool) {
            return $this->unknownTool($name, $arguments, $taskRun);
        }

        if ($tool->kind === ToolKind::Booking && ! $allowBooking) {
            $this->log($taskRun, $tool->name, false, $arguments, ['error' => 'Booking action disabled by workspace permissions.']);
            $reply = 'I can share information but cannot make bookings here. Please ask to speak with our team and they will help you book.';

            return new ToolOutcome($reply, $reply, final: true);
        }

        ['arguments' => $arguments, 'missing' => $missing] = $this->websiteToolRunner->prepareArguments($tool, $arguments, $contactPhone);

        if ($missing !== []) {
            return new ToolOutcome('Missing required input: '.implode(', ', $missing).'. Ask the customer for it. Do not guess.');
        }

        if (! $tool->kind->needsConfirmation()) {
            try {
                return new ToolOutcome($this->websiteActions->read($agent, $taskRun, $tool, $arguments)['text']);
            } catch (McpException $exception) {
                $this->log($taskRun, $tool->name, false, $arguments, ['error' => $exception->getMessage()]);

                return new ToolOutcome($exception->getMessage(), handoverReason: "Website tool {$tool->name} failed: {$exception->getMessage()}");
            }
        }

        $question = $this->websiteActions->holdForConfirmation($taskRun, $tool, $arguments);

        return new ToolOutcome($question, $question, final: true);
    }

    /**
     * Tell the model the tool does not exist so it can choose a real one.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function unknownTool(string $name, array $arguments, AgentTaskRun $taskRun): ToolOutcome
    {
        $this->log($taskRun, Str::limit($name, 60, ''), false, $arguments, ['error' => 'Unknown tool.']);

        return new ToolOutcome(
            'There is no tool with that name. Use only the listed tools, or reply to the customer with "tool_call": null.',
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function searchKnowledge(array $arguments, InstalledAgent $agent, AgentTaskRun $taskRun, bool $allowFaq): ToolOutcome
    {
        $query = trim((string) ($arguments['query'] ?? ''));
        $found = $allowFaq && $query !== '' ? $this->knowledgeRetriever->approvedForAgent($agent, $query) : collect();

        $this->log($taskRun, 'search_knowledge', true, ['query' => $query], ['found' => $found->pluck('title')->all()]);

        return new ToolOutcome(
            $found->isEmpty()
                ? 'No approved information matches that search.'
                : $found->map(fn (array $item): string => "[{$item['type']}] {$item['title']}: {$item['content']}")->implode("\n"),
            knowledge: $found->all(),
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function saveCustomerDetails(array $arguments, AgentTaskRun $taskRun, ?int $conversationId): ToolOutcome
    {
        $details = collect($arguments)
            ->filter(fn (mixed $value): bool => is_scalar($value) && trim((string) $value) !== '')
            ->map(fn (mixed $value): string => Str::limit(trim(strip_tags((string) $value)), 300, ''))
            ->take(10);

        if ($details->isEmpty()) {
            return new ToolOutcome('Nothing was provided to save.');
        }

        $summary = $details->map(fn (string $value, string|int $key): string => Str::headline((string) $key).": {$value}")->implode('; ');
        $taskRun->update(['collected_data' => array_merge($taskRun->collected_data ?? [], ['customer_details' => $details->all()])]);

        if ($conversationId !== null) {
            ConversationNote::query()->create([
                'conversation_id' => $conversationId,
                'user_id' => null,
                'body' => "Customer details: {$summary}",
            ]);
        }

        $this->log($taskRun, 'save_customer_details', true, $details->all(), []);

        return new ToolOutcome('The details were saved for the team.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function handover(array $arguments, AgentTaskRun $taskRun): ToolOutcome
    {
        $reason = Str::limit(trim((string) ($arguments['reason'] ?? '')), 300, '') ?: 'The agent asked for staff help.';
        $this->log($taskRun, 'handover_to_staff', true, ['reason' => $reason], []);

        return new ToolOutcome($reason, handoverReason: $reason);
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $confirmation
     */
    private function log(AgentTaskRun $taskRun, string $step, bool $succeeded, array $request, array $confirmation): void
    {
        AgentTaskStep::query()->create([
            'task_run_id' => $taskRun->getKey(),
            'step_key' => $step,
            'status' => $succeeded ? 'completed' : 'failed',
            'request_payload' => $request,
            'confirmation_payload' => $confirmation,
        ]);
    }
}
