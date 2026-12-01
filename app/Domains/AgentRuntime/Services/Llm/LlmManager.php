<?php

namespace App\Domains\AgentRuntime\Services\Llm;

use Illuminate\Support\Facades\Log;

class LlmManager
{
    /**
     * Resolve the configured LLM driver, falling back to MockClinicLlmDriver when no key is set.
     */
    public function driver(?string $override = null): LlmDriverInterface
    {
        $driverName = $override ?? (string) config('ai.driver', 'mock');

        if ($driverName === 'gemini') {
            $apiKey = trim((string) config('ai.gemini.api_key'));

            if ($apiKey !== '') {
                return new GeminiLlmDriver(
                    apiKey: $apiKey,
                    model: (string) config('ai.gemini.model', 'gemini-2.0-flash'),
                    baseUrl: (string) config('ai.gemini.base_url'),
                );
            }

            Log::warning('AI_DRIVER=gemini configured without AI_GEMINI_API_KEY; falling back to mock driver.');
        }

        if ($driverName === 'openai') {
            $apiKey = trim((string) config('ai.openai.api_key'));

            if ($apiKey !== '') {
                return new OpenAiCompatibleLlmDriver(
                    apiKey: $apiKey,
                    model: (string) config('ai.openai.model', 'gpt-4o-mini'),
                    baseUrl: (string) config('ai.openai.base_url'),
                );
            }

            Log::warning('AI_DRIVER=openai configured without AI_OPENAI_API_KEY; falling back to mock driver.');
        }

        return new MockClinicLlmDriver;
    }
}
