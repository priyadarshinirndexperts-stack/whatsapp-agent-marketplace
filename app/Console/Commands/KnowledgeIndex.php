<?php

namespace App\Console\Commands;

use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Services\EmbeddingClient;
use App\Domains\KnowledgeHub\Services\KnowledgeIndexer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('knowledge:index {--force : Re-index entries that already have vectors}')]
#[Description('Create search vectors for knowledge entries')]
class KnowledgeIndex extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(EmbeddingClient $embeddings, KnowledgeIndexer $indexer): int
    {
        if (! $embeddings->isConfigured()) {
            $this->error('Set AI_EMBEDDINGS_API_KEY (or AI_GEMINI_API_KEY) in .env first.');

            return self::FAILURE;
        }

        $indexed = 0;
        $failed = 0;

        KnowledgeVersion::query()
            ->with('source')
            ->when(! $this->option('force'), fn ($query) => $query->whereDoesntHave(
                'chunks',
                fn ($chunks) => $chunks->where('embedding_model', $embeddings->model()),
            ))
            ->chunkById(50, function ($versions) use ($indexer, &$indexed, &$failed): void {
                foreach ($versions as $version) {
                    try {
                        $indexer->index($version);
                        $indexed++;
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->warn("Entry version {$version->getKey()} failed: {$exception->getMessage()}");
                    }
                }
            });

        $this->info("Indexed {$indexed} entry version(s); {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
