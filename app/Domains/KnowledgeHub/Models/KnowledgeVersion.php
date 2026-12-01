<?php

namespace App\Domains\KnowledgeHub\Models;

use App\Domains\KnowledgeHub\Jobs\IndexKnowledgeVersionJob;
use App\Domains\KnowledgeHub\Services\EmbeddingClient;
use App\Models\User;
use Database\Factories\KnowledgeVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'knowledge_source_id',
    'version',
    'content',
    'metadata',
    'is_approved',
    'approved_by',
    'approved_at',
])]
class KnowledgeVersion extends Model
{
    /** @use HasFactory<KnowledgeVersionFactory> */
    use HasFactory;

    protected $table = 'knowledge_versions';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): KnowledgeVersionFactory
    {
        return KnowledgeVersionFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'metadata' => 'array',
            'is_approved' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Keep the vector search index in step with the text. Does nothing until an embeddings key is configured.
     */
    protected static function booted(): void
    {
        static::saved(function (self $version): void {
            if (($version->wasRecentlyCreated || $version->wasChanged('content'))
                && app(EmbeddingClient::class)->isConfigured()) {
                IndexKnowledgeVersionJob::dispatch($version)->afterCommit();
            }
        });
    }

    /**
     * Searchable pieces of this version with their vectors.
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class, 'knowledge_version_id')->orderBy('position');
    }

    /**
     * Parent knowledge source.
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSource::class, 'knowledge_source_id');
    }

    /**
     * User who approved this version.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
