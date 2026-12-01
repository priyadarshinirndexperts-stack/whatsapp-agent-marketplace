<?php

namespace App\Domains\KnowledgeHub\Enums;

enum WebsiteImportStatus: string
{
    case Queued = 'queued';
    case Crawling = 'crawling';
    case Extracting = 'extracting';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * Get a human-readable progress label for the import.
     */
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Waiting to start',
            self::Crawling => 'Reading your website',
            self::Extracting => 'Writing your knowledge entries',
            self::Completed => 'Finished',
            self::Failed => 'Failed',
        };
    }

    /**
     * Whether the import is still running in the background.
     */
    public function isRunning(): bool
    {
        return in_array($this, [self::Queued, self::Crawling, self::Extracting], true);
    }
}
