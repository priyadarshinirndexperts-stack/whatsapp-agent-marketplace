<?php

namespace App\Domains\AgentRuntime\DTOs;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;

class AgentTurnResult
{
    /**
     * Create a structured result from a single AgentRuntime turn.
     *
     * @param  array<int, string>  $knowledgeTitlesUsed
     * @param  array<string, string>  $leadDetails  Real estate lead details known after this turn.
     */
    public function __construct(
        public string $replyText,
        public int $taskRunId,
        public TaskRunStatus $taskStatus,
        public ?string $verifiedExternalRef = null,
        public bool $escalated = false,
        public array $knowledgeTitlesUsed = [],
        public array $leadDetails = [],
    ) {}
}
