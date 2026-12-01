<?php

namespace App\Domains\KnowledgeHub\Models;

use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use App\Models\User;
use Database\Factories\WebsiteKnowledgeImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'installed_agent_id',
    'requested_by',
    'url',
    'status',
    'pages_crawled',
    'entries_created',
    'failed_pages',
    'retry_urls',
    'error_message',
    'completed_at',
])]
class WebsiteKnowledgeImport extends Model
{
    /** @use HasFactory<WebsiteKnowledgeImportFactory> */
    use HasFactory;

    protected $table = 'website_knowledge_imports';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): WebsiteKnowledgeImportFactory
    {
        return WebsiteKnowledgeImportFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WebsiteImportStatus::class,
            'pages_crawled' => 'integer',
            'entries_created' => 'integer',
            'failed_pages' => 'array',
            'retry_urls' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that requested this import.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Agent the imported entries are linked to, if started from onboarding.
     */
    public function installedAgent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class);
    }

    /**
     * User who started the import.
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
