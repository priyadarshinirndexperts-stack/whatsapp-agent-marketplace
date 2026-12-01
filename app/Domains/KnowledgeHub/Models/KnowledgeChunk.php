<?php

namespace App\Domains\KnowledgeHub\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'knowledge_version_id',
    'position',
    'content',
    'embedding',
    'embedding_model',
])]
class KnowledgeChunk extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'embedding' => 'array',
        ];
    }

    /**
     * Knowledge version this piece of text belongs to.
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(KnowledgeVersion::class, 'knowledge_version_id');
    }
}
