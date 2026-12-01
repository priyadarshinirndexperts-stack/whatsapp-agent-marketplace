<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use Illuminate\Support\Facades\DB;

class KnowledgeIndexer
{
    public function __construct(
        private TextChunker $chunker,
        private EmbeddingClient $embeddings,
    ) {}

    /**
     * Replace a version's searchable pieces with freshly embedded ones.
     */
    public function index(KnowledgeVersion $version): int
    {
        $title = (string) $version->source?->title;
        $pieces = $this->chunker->split((string) $version->content);
        $vectors = $pieces === [] ? [] : $this->embeddings->embedDocuments($title, $pieces);

        DB::transaction(function () use ($version, $pieces, $vectors): void {
            $version->chunks()->delete();

            foreach ($pieces as $position => $piece) {
                $version->chunks()->create([
                    'position' => $position,
                    'content' => $piece,
                    'embedding' => $vectors[$position],
                    'embedding_model' => $this->embeddings->model(),
                ]);
            }
        });

        return count($pieces);
    }
}
