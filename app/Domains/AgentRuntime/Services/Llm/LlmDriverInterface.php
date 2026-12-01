<?php

namespace App\Domains\AgentRuntime\Services\Llm;

use App\Domains\AgentRuntime\DTOs\ChatReply;
use App\Domains\AgentRuntime\DTOs\LlmDecision;

interface LlmDriverInterface
{
    /**
     * Generate a structured agent decision from conversation history and system context.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function decide(string $systemPrompt, array $messages, array $context = []): LlmDecision;

    /**
     * Run a single structured completion and return the decoded JSON object.
     *
     * Returns an empty array when the driver cannot produce structured output.
     *
     * @return array<string, mixed>
     */
    public function completeJson(string $systemPrompt, string $userContent): array;

    /**
     * Let the model reply or request tools using the provider's native tool calling.
     *
     * Messages use the roles "user", "assistant" (optionally with "tool_calls") and "tool" (with
     * "tool_call_id" and "name"). Each tool has a name, a description and a JSON schema of its inputs.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function chat(string $systemPrompt, array $messages, array $tools): ChatReply;
}
