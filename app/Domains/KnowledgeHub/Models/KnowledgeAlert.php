<?php

namespace App\Domains\KnowledgeHub\Models;

use App\Domains\KnowledgeHub\Enums\KnowledgeAlertType;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'installed_agent_id',
    'type',
    'severity',
    'alert_key',
    'message',
    'resolved_at',
])]
class KnowledgeAlert extends Model
{
    protected $table = 'knowledge_alerts';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => KnowledgeAlertType::class,
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this alert.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Installed agent affected by this alert, if scoped to one agent.
     */
    public function installedAgent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class, 'installed_agent_id');
    }
}
