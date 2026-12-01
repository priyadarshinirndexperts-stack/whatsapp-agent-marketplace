<?php

namespace App\Domains\KnowledgeHub\Jobs;

use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Domains\KnowledgeHub\Services\WebsiteKnowledgeBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;
use Throwable;

class BuildKnowledgeFromWebsiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * Create a new website knowledge import job instance.
     */
    public function __construct(public WebsiteKnowledgeImport $import) {}

    /**
     * Crawl the client's website and create draft knowledge entries for review.
     */
    public function handle(WebsiteKnowledgeBuilder $builder): void
    {
        try {
            $builder->run($this->import);
        } catch (InvalidArgumentException $exception) {
            $this->markFailed($exception->getMessage());
        }
    }

    /**
     * Record unexpected failures so the onboarding screen stops waiting.
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed('Something went wrong while reading your website. Please try again or add your details manually.');
    }

    private function markFailed(string $message): void
    {
        $this->import->update([
            'status' => WebsiteImportStatus::Failed,
            'error_message' => $message,
            'completed_at' => now(),
        ]);
    }
}
