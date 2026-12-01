<?php

namespace App\Domains\AgentRuntime\DTOs;

/**
 * A model reply when tools are offered: either text for the customer or tool requests.
 */
class ChatReply
{
    /**
     * @param  array<int, array{id: string, name: string, arguments: array<string, mixed>}>  $toolCalls
     */
    public function __construct(
        public string $text = '',
        public array $toolCalls = [],
    ) {}
}
