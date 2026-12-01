<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\KnowledgeHub\Models\KnowledgeChunk;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\Marketplace\Models\InstalledAgent;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class KnowledgeRetriever
{
    private const MAX_PROMPT_ENTRIES = 20;

    private const MAX_ENTRY_CHARS = 1200;

    private const MAX_SEARCH_RESULTS = 8;

    private const MAX_CHUNKS_PER_ENTRY = 3;

    public function __construct(private EmbeddingClient $embeddings) {}

    /**
     * Retrieve only approved knowledge entries authorized for the given agent.
     *
     * With embeddings configured, a question returns just the entries close to it in meaning (possibly none).
     * Otherwise, or if search is unavailable, entries are ranked by matching words.
     *
     * @return Collection<int, array{source_id: int, type: string, title: string, version: int, content: string}>
     */
    public function approvedForAgent(InstalledAgent $agent, ?string $queryText = null): Collection
    {
        $sources = KnowledgeSource::query()
            ->where('business_id', $agent->business_id)
            ->whereHas('installedAgents', function ($query) use ($agent): void {
                $query->where('installed_agents.id', $agent->getKey());
            })
            ->with('approvedVersion')
            ->get()
            ->filter(fn (KnowledgeSource $source): bool => $source->approvedVersion !== null)
            ->values();

        if (trim((string) $queryText) !== '' && $sources->isNotEmpty() && $this->embeddings->isConfigured()) {
            $matches = $this->searchByMeaning($sources, trim((string) $queryText));

            if ($matches !== null) {
                return $matches;
            }
        }

        $entries = $sources
            ->map(function (KnowledgeSource $source): array {
                $approved = $source->approvedVersion;

                return [
                    'source_id' => $source->getKey(),
                    'type' => $source->type->value,
                    'title' => $source->title,
                    'version' => (int) $approved->version,
                    'content' => Str::limit((string) $approved->content, self::MAX_ENTRY_CHARS, '...'),
                ];
            })
            ->values();

        if ($entries->count() <= self::MAX_PROMPT_ENTRIES || trim((string) $queryText) === '') {
            return $entries->take(self::MAX_PROMPT_ENTRIES)->values();
        }

        $keywords = collect(preg_split('/[^a-z0-9]+/i', Str::lower((string) $queryText)) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3)
            ->unique()
            ->values()
            ->all();

        if ($keywords === []) {
            return $entries->take(self::MAX_PROMPT_ENTRIES)->values();
        }

        return $entries
            ->sortByDesc(function (array $entry) use ($keywords): int {
                $haystack = Str::lower($entry['title'].' '.$entry['content']);
                $score = 0;

                foreach ($keywords as $word) {
                    if (str_contains($haystack, $word)) {
                        $score += str_contains(Str::lower($entry['title']), $word) ? 3 : 1;
                    }
                }

                return $score;
            })
            ->take(self::MAX_PROMPT_ENTRIES)
            ->values();
    }

    /**
     * Entries whose pieces are closest in meaning to the question.
     *
     * Returns null when search cannot be trusted (an entry is not indexed yet, or the service fails), so the
     * caller falls back to word matching instead of silently hiding knowledge.
     *
     * @param  Collection<int, KnowledgeSource>  $sources
     * @return Collection<int, array{source_id: int, type: string, title: string, version: int, content: string}>|null
     */
    private function searchByMeaning(Collection $sources, string $queryText): ?Collection
    {
        $chunks = KnowledgeChunk::query()
            ->whereIn('knowledge_version_id', $sources->map(fn (KnowledgeSource $source): int => $source->approvedVersion->getKey()))
            ->where('embedding_model', $this->embeddings->model())
            ->orderBy('position')
            ->get()
            ->groupBy('knowledge_version_id');

        if ($chunks->count() < $sources->count()) {
            return null;
        }

        try {
            $queryVector = $this->embeddings->embedQuery($queryText);
        } catch (Throwable $exception) {
            Log::warning('Knowledge search by meaning failed; matching words instead', ['error' => $exception->getMessage()]);

            return null;
        }

        $minimum = (float) config('ai.embeddings.min_score');

        return $sources
            ->map(function (KnowledgeSource $source) use ($chunks, $queryVector, $minimum): ?array {
                $approved = $source->approvedVersion;
                $relevant = $chunks[$approved->getKey()]
                    ->map(fn (KnowledgeChunk $chunk): array => [
                        'chunk' => $chunk,
                        'score' => $this->similarity($queryVector, $chunk->embedding),
                    ])
                    ->filter(fn (array $scored): bool => $scored['score'] >= $minimum)
                    ->sortByDesc('score')
                    ->take(self::MAX_CHUNKS_PER_ENTRY);

                if ($relevant->isEmpty()) {
                    return null;
                }

                return [
                    'score' => $relevant->max('score'),
                    'source_id' => $source->getKey(),
                    'type' => $source->type->value,
                    'title' => $source->title,
                    'version' => (int) $approved->version,
                    'content' => $relevant->sortBy('chunk.position')->map(fn (array $scored): string => $scored['chunk']->content)->implode(' ... '),
                ];
            })
            ->filter()
            ->sortByDesc('score')
            ->take(self::MAX_SEARCH_RESULTS)
            ->map(fn (array $entry): array => Arr::except($entry, 'score'))
            ->values();
    }

    /**
     * Cosine similarity of two vectors.
     *
     * @param  array<int, float>  $first
     * @param  array<int, float>  $second
     */
    private function similarity(array $first, array $second): float
    {
        if (count($first) !== count($second)) {
            return 0.0;
        }

        $dot = $firstLength = $secondLength = 0.0;

        foreach ($first as $index => $value) {
            $dot += $value * $second[$index];
            $firstLength += $value ** 2;
            $secondLength += $second[$index] ** 2;
        }

        return $firstLength > 0 && $secondLength > 0 ? $dot / (sqrt($firstLength) * sqrt($secondLength)) : 0.0;
    }
}
