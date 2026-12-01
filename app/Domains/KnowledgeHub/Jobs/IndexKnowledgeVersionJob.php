<?php

namespace App\Domains\KnowledgeHub\Jobs;

use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Services\KnowledgeIndexer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexKnowledgeVersionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 60, 120, 300];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public KnowledgeVersion $version) {}

    /**
     * Embed the version's text so agents can search it by meaning.
     */
    public function handle(KnowledgeIndexer $indexer): void
    {
        $indexer->index($this->version);
    }
}
