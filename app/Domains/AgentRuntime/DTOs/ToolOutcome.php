<?php

namespace App\Domains\AgentRuntime\DTOs;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;

/**
 * What happened when the agent used a tool.
 */
class ToolOutcome
{
    /**
     * @param  string  $observation  Result handed back to the model so it can decide the next step.
     * @param  ?string  $reply  Text that is safe to send the customer if the turn ends here.
     * @param  bool  $final  Whether the turn ends now with $reply, so the model cannot reword a verified result.
     * @param  ?string  $handoverReason  Set when staff must take over.
     * @param  array<int, array<string, mixed>>  $knowledge  Knowledge entries found by the tool.
     */
    public function __construct(
        public string $observation,
        public ?string $reply = null,
        public bool $final = false,
        public ?string $handoverReason = null,
        public bool $needsStaffToConfirm = false,
        public array $knowledge = [],
        public ?TaskRunStatus $status = null,
        public ?string $externalRef = null,
    ) {}
}
