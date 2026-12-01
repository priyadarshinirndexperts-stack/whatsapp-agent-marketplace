<?php

namespace App\Domains\AgentRuntime\Services\Llm;

use App\Domains\AgentRuntime\DTOs\ChatReply;
use App\Domains\AgentRuntime\DTOs\LlmDecision;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

class OpenAiCompatibleLlmDriver implements LlmDriverInterface
{
    private const MAX_RATE_LIMIT_WAIT_SECONDS = 10;

    public function __construct(
        private string $apiKey,
        private string $model,
        private string $baseUrl,
    ) {}

    /**
     * Generate a structured agent decision via an OpenAI-compatible chat completions endpoint.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function decide(string $systemPrompt, array $messages, array $context = []): LlmDecision
    {
        $formattedMessages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($messages as $message) {
            $formattedMessages[] = [
                'role' => ($message['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user',
                'content' => (string) ($message['content'] ?? ''),
            ];
        }

        $endpoint = rtrim($this->baseUrl, '/').'/chat/completions';

        $send = fn (): Response => $this->httpClient()
            ->withToken($this->apiKey)
            ->post($endpoint, [
                'model' => $this->model,
                'messages' => $formattedMessages,
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.2,
            ]);

        $response = $send();

        if ($toolCall = $this->nativeToolCall($response)) {
            return new LlmDecision(replyText: '', toolCall: $toolCall, raw: ['recovered_tool_call' => $toolCall]);
        }

        // One retry for a short rate limit, or for a reply the provider rejected as invalid JSON.
        $wait = (int) ceil((float) $response->header('Retry-After'));

        if ($response->status() === 429 && $wait > 0 && $wait <= self::MAX_RATE_LIMIT_WAIT_SECONDS) {
            Sleep::for($wait)->seconds();
            $response = $send();
        } elseif ($response->status() === 400 && $response->json('error.code') === 'json_validate_failed') {
            $response = $send();
        }

        $raw = $response->throw()->json() ?? [];
        $text = trim((string) data_get($raw, 'choices.0.message.content', '{}'));
        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;
        $decoded = json_decode($cleanJson, true);

        if (! is_array($decoded)) {
            return new LlmDecision(
                replyText: $text !== '' ? $text : 'I could not process that request right now.',
                raw: $raw,
            );
        }

        return new LlmDecision(
            replyText: (string) ($decoded['reply_text'] ?? 'How can I assist you today?'),
            intent: (string) ($decoded['intent'] ?? 'general'),
            toolCall: is_array($decoded['tool_call'] ?? null) ? $decoded['tool_call'] : null,
            shouldEscalate: (bool) ($decoded['should_escalate'] ?? false),
            escalationReason: isset($decoded['escalation_reason']) ? (string) $decoded['escalation_reason'] : null,
            raw: $decoded,
        );
    }

    /**
     * Some models (such as gpt-oss on Groq) call a listed tool natively, which the provider rejects because no
     * native tools were declared. Read the intended call from the error; the agent still validates it.
     *
     * @return array{name: string, arguments: array<string, mixed>}|null
     */
    private function nativeToolCall(Response $response): ?array
    {
        if ($response->status() !== 400 || $response->json('error.code') !== 'tool_use_failed') {
            return null;
        }

        $call = json_decode((string) $response->json('error.failed_generation'), true);

        // The wanted tool may be wrapped, e.g. {"name": "tool_call", "arguments": {"name": ..., "arguments": ...}}.
        for ($depth = 0; $depth < 3 && is_array($call); $depth++) {
            $name = Str::afterLast((string) ($call['name'] ?? ''), '.');
            $arguments = $call['arguments'] ?? [];

            if (in_array($name, ['', 'tool_call', 'json'], true)) {
                $call = is_array($arguments) && isset($arguments['tool_call']) ? $arguments['tool_call'] : ($call['tool_call'] ?? $arguments);

                continue;
            }

            return preg_match('/^[a-z_]+$/', $name) === 1 && is_array($arguments)
                ? ['name' => $name, 'arguments' => $arguments]
                : null;
        }

        return null;
    }

    /**
     * Chat with native tool calling via the chat completions endpoint.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function chat(string $systemPrompt, array $messages, array $tools): ChatReply
    {
        $formatted = [['role' => 'system', 'content' => $systemPrompt]];

        foreach ($messages as $message) {
            $formatted[] = match (true) {
                $message['role'] === 'tool' => ['role' => 'tool', 'tool_call_id' => $message['tool_call_id'], 'content' => (string) $message['content']],
                ! empty($message['tool_calls']) => ['role' => 'assistant', 'content' => (string) ($message['content'] ?? ''), 'tool_calls' => array_map(fn (array $call): array => [
                    'id' => $call['id'],
                    'type' => 'function',
                    'function' => ['name' => $call['name'], 'arguments' => (string) json_encode((object) $call['arguments'])],
                ], $message['tool_calls'])],
                default => ['role' => $message['role'], 'content' => (string) $message['content']],
            };
        }

        $payload = ['model' => $this->model, 'messages' => $formatted, 'temperature' => 0.2];

        if ($tools !== []) {
            $payload['tools'] = array_map(fn (array $tool): array => ['type' => 'function', 'function' => $tool], $tools);
            $payload['tool_choice'] = 'auto';
        }

        $send = fn (): Response => $this->httpClient()
            ->timeout(40)
            ->withToken($this->apiKey)
            ->post(rtrim($this->baseUrl, '/').'/chat/completions', $payload);

        $response = $send();
        $wait = (int) ceil((float) $response->header('Retry-After'));

        if ($response->status() === 429 && $wait > 0 && $wait <= self::MAX_RATE_LIMIT_WAIT_SECONDS) {
            Sleep::for($wait)->seconds();
            $response = $send();
        } elseif ($response->status() === 400 && $response->json('error.code') === 'tool_use_failed') {
            // The model produced a malformed tool request; a second attempt usually succeeds.
            $response = $send();
        }

        $message = (array) $response->throw()->json('choices.0.message');
        $calls = [];

        foreach ((array) ($message['tool_calls'] ?? []) as $call) {
            $arguments = json_decode((string) data_get($call, 'function.arguments', '{}'), true);

            $calls[] = [
                'id' => (string) ($call['id'] ?? Str::random(12)),
                'name' => (string) data_get($call, 'function.name', ''),
                'arguments' => is_array($arguments) ? $arguments : [],
            ];
        }

        return new ChatReply(trim((string) ($message['content'] ?? '')), $calls);
    }

    /**
     * Run a single structured completion via the chat completions endpoint.
     *
     * @return array<string, mixed>
     */
    public function completeJson(string $systemPrompt, string $userContent): array
    {
        $endpoint = rtrim($this->baseUrl, '/').'/chat/completions';

        $response = $this->httpClient()
            ->timeout(60)
            ->withToken($this->apiKey)
            ->post($endpoint, [
                'model' => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userContent],
                ],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.1,
            ])
            ->throw();

        $text = trim((string) data_get($response->json() ?? [], 'choices.0.message.content', ''));
        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;
        $decoded = json_decode($cleanJson, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Build an HTTP client with Windows CA bundle fallback if needed.
     */
    private function httpClient(): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout(25);
        $caBundle = $this->resolveCaBundle();

        if ($caBundle !== null) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        return $request;
    }

    private function resolveCaBundle(): ?string
    {
        $configured = trim((string) config('whatsapp.ca_bundle'));

        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $hasIniCa = trim((string) ini_get('curl.cainfo')) !== ''
            || trim((string) ini_get('openssl.cafile')) !== '';

        if (! $hasIniCa && is_file(storage_path('certs/cacert.pem'))) {
            return storage_path('certs/cacert.pem');
        }

        return null;
    }
}
