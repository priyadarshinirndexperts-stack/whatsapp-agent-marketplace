<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Agent LLM Driver
    |--------------------------------------------------------------------------
    | Supported: "mock", "gemini", "openai" (works with OpenAI, Groq, etc.)
    */

    'driver' => env('AI_DRIVER', 'mock'),

    /*
    | Conversation memory sent to the model: the most recent messages, up to a total size.
    | Older messages stay in the Team Inbox but are not sent.
    */
    'memory_messages' => (int) env('AI_MEMORY_MESSAGES', 50),

    'memory_characters' => (int) env('AI_MEMORY_CHARACTERS', 24000),

    'gemini' => [
        'api_key' => env('AI_GEMINI_API_KEY', ''),
        'model' => env('AI_GEMINI_MODEL', 'gemini-2.0-flash'),
        'base_url' => env('AI_GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

    'openai' => [
        'api_key' => env('AI_OPENAI_API_KEY', ''),
        'model' => env('AI_OPENAI_MODEL', 'gpt-4o-mini'),
        'base_url' => env('AI_OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Knowledge Search Embeddings (vectors)
    |--------------------------------------------------------------------------
    | With a Gemini API key, approved knowledge is searched by meaning. Without
    | one, search falls back to matching words. After adding a key, run
    | "php artisan knowledge:index" to index existing entries. Raise min_score
    | if unrelated entries are returned; lower it if relevant ones are missed.
    */

    'embeddings' => [
        'api_key' => env('AI_EMBEDDINGS_API_KEY', env('AI_GEMINI_API_KEY', '')),
        'model' => env('AI_EMBEDDINGS_MODEL', 'gemini-embedding-2'),
        'base_url' => env('AI_EMBEDDINGS_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'dimensions' => (int) env('AI_EMBEDDINGS_DIMENSIONS', 768),
        'min_score' => (float) env('AI_EMBEDDINGS_MIN_SCORE', 0.64),
    ],
];
