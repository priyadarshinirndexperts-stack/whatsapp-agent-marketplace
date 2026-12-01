<?php

namespace App\Domains\KnowledgeHub\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Turns text into vectors with the Gemini embeddings API.
 */
class EmbeddingClient
{
    private const BATCH_SIZE = 50;

    public function isConfigured(): bool
    {
        return trim((string) config('ai.embeddings.api_key')) !== '';
    }

    public function model(): string
    {
        return (string) config('ai.embeddings.model');
    }

    /**
     * Embed pieces of knowledge so they can be searched.
     *
     * @param  array<int, string>  $texts
     * @return array<int, array<int, float>> One vector per text, in the same order.
     */
    public function embedDocuments(string $title, array $texts): array
    {
        $vectors = [];

        foreach (array_chunk($texts, self::BATCH_SIZE) as $batch) {
            array_push($vectors, ...$this->embed(
                array_map(fn (string $text): string => "title: {$title} | text: {$text}", $batch),
                timeout: 60,
            ));
        }

        return $vectors;
    }

    /**
     * Embed a customer question.
     *
     * @return array<int, float>
     */
    public function embedQuery(string $query): array
    {
        return $this->embed(["task: search result | query: {$query}"], timeout: 15)[0];
    }

    /**
     * @param  array<int, string>  $inputs
     * @return array<int, array<int, float>>
     */
    private function embed(array $inputs, int $timeout): array
    {
        $model = "models/{$this->model()}";
        $request = Http::acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->withHeaders(['x-goog-api-key' => trim((string) config('ai.embeddings.api_key'))]);

        $caBundle = trim((string) config('whatsapp.ca_bundle'));

        if ($caBundle === '' && trim((string) ini_get('curl.cainfo')) === '' && trim((string) ini_get('openssl.cafile')) === '') {
            $caBundle = storage_path('certs/cacert.pem');
        }

        if ($caBundle !== '' && is_file($caBundle)) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        $response = $request->post(rtrim((string) config('ai.embeddings.base_url'), '/')."/{$model}:batchEmbedContents", [
            'requests' => array_map(fn (string $input): array => [
                'model' => $model,
                'content' => ['parts' => [['text' => $input]]],
                'outputDimensionality' => (int) config('ai.embeddings.dimensions'),
            ], $inputs),
        ])->throw();

        $vectors = array_column((array) $response->json('embeddings'), 'values');

        if (count($vectors) !== count($inputs)) {
            throw new RuntimeException('The embeddings service returned an unexpected number of vectors.');
        }

        return $vectors;
    }
}
