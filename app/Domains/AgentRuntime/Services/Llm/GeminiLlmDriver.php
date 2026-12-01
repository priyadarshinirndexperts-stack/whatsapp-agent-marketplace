<?php

namespace App\Domains\AgentRuntime\Services\Llm;

use App\Domains\AgentRuntime\DTOs\ChatReply;
use App\Domains\AgentRuntime\DTOs\LlmDecision;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class GeminiLlmDriver implements LlmDriverInterface
{
    public function __construct(
        private string $apiKey,
        private string $model,
        private string $baseUrl,
    ) {}

    /**
     * Generate a structured agent decision via the Google Gemini REST API.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    public function decide(string $systemPrompt, array $messages, array $context = []): LlmDecision
    {
        $contents = [];

        foreach ($messages as $message) {
            $contents[] = [
                'role' => ($message['role'] ?? 'user') === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) ($message['content'] ?? '')]],
            ];
        }

        $endpoint = rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent?key={$this->apiKey}";

        $response = $this->httpClient()
            ->post($endpoint, [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.2,
                ],
            ])
            ->throw();

        $raw = $response->json() ?? [];
        $text = (string) data_get($raw, 'candidates.0.content.parts.0.text', '{}');
        $decoded = json_decode($text, true);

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
     * Chat with native function calling via the Gemini generateContent endpoint.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function chat(string $systemPrompt, array $messages, array $tools): ChatReply
    {
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'tool') {
                $contents[] = ['role' => 'user', 'parts' => [['functionResponse' => [
                    'name' => $message['name'],
                    'response' => ['result' => (string) $message['content']],
                ]]]];
            } elseif (! empty($message['tool_calls'])) {
                // Gemini requires its own call parts (including thought signatures) to be sent back unchanged.
                $contents[] = ['role' => 'model', 'parts' => array_map(fn (array $call): array => $call['provider_part'] ?? ['functionCall' => [
                    'name' => $call['name'],
                    'args' => (object) $call['arguments'],
                ]], $message['tool_calls'])];
            } else {
                $contents[] = ['role' => $message['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => (string) $message['content']]]];
            }
        }

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => 0.2],
        ];

        if ($tools !== []) {
            $payload['tools'] = [['functionDeclarations' => array_map(fn (array $tool): array => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'parametersJsonSchema' => $tool['parameters'],
            ], $tools)]];
        }

        $parts = (array) $this->httpClient()
            ->timeout(40)
            ->post(rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent?key={$this->apiKey}", $payload)
            ->throw()
            ->json('candidates.0.content.parts');

        $text = '';
        $calls = [];

        foreach ($parts as $part) {
            if (isset($part['functionCall'])) {
                $calls[] = [
                    'id' => (string) ($part['functionCall']['id'] ?? 'call_'.count($calls)),
                    'name' => (string) ($part['functionCall']['name'] ?? ''),
                    'arguments' => (array) ($part['functionCall']['args'] ?? []),
                    'provider_part' => $part,
                ];
            } elseif (! ($part['thought'] ?? false)) {
                $text .= (string) ($part['text'] ?? '');
            }
        }

        return new ChatReply(trim($text), $calls);
    }

    /**
     * Run a single structured completion via the Gemini generateContent endpoint.
     *
     * @return array<string, mixed>
     */
    public function completeJson(string $systemPrompt, string $userContent): array
    {
        $endpoint = rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent?key={$this->apiKey}";

        $response = $this->httpClient()
            ->timeout(60)
            ->post($endpoint, [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $userContent]]],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.1,
                ],
            ])
            ->throw();

        $decoded = json_decode((string) data_get($response->json() ?? [], 'candidates.0.content.parts.0.text', ''), true);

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
