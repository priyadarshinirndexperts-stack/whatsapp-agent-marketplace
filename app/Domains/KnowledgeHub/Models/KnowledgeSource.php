<?php

namespace App\Domains\KnowledgeHub\Models;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Database\Factories\KnowledgeSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'business_id',
    'type',
    'title',
    'is_shared',
    'last_verified_at',
])]
class KnowledgeSource extends Model
{
    /** @use HasFactory<KnowledgeSourceFactory> */
    use HasFactory;

    protected $table = 'knowledge_sources';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): KnowledgeSourceFactory
    {
        return KnowledgeSourceFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => KnowledgeSourceType::class,
            'is_shared' => 'boolean',
            'last_verified_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this knowledge source.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * All versions recorded for this knowledge source.
     */
    public function versions(): HasMany
    {
        return $this->hasMany(KnowledgeVersion::class, 'knowledge_source_id')
            ->orderByDesc('version');
    }

    /**
     * Latest version (draft or approved).
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(KnowledgeVersion::class, 'knowledge_source_id')
            ->ofMany('version', 'max');
    }

    /**
     * Latest approved version available to live agents.
     */
    public function approvedVersion(): HasOne
    {
        return $this->hasOne(KnowledgeVersion::class, 'knowledge_source_id')
            ->ofMany(['version' => 'max'], function ($query): void {
                $query->where('is_approved', true);
            });
    }

    /**
     * Agents authorized to read this knowledge source.
     */
    public function installedAgents(): BelongsToMany
    {
        return $this->belongsToMany(InstalledAgent::class, 'agent_knowledge_links')
            ->withTimestamps();
    }
}
