<?php

namespace App\Domains\AgentRuntime\DTOs;

class LlmDecision
{
    /**
     * Create a structured LLM turn decision.
     *
     * @param  array{name: string, arguments: array<string, mixed>}|null  $toolCall
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $replyText,
        public string $intent = 'general',
        public ?array $toolCall = null,
        public bool $shouldEscalate = false,
        public ?string $escalationReason = null,
        public array $raw = [],
    ) {}
}
