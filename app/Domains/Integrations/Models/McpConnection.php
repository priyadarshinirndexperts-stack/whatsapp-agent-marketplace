<?php

namespace App\Domains\Integrations\Models;

use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'installed_agent_id',
    'url',
    'access_token',
    'status',
    'write_bookings_to_calendar',
    'last_error',
    'last_synced_at',
])]
#[Hidden(['access_token'])]
class McpConnection extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'status' => IntegrationStatus::class,
            'write_bookings_to_calendar' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * Agent (custom or marketplace) that may use this server's allowed tools.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class, 'installed_agent_id');
    }

    /**
     * Tools the server offers.
     */
    public function tools(): HasMany
    {
        return $this->hasMany(AgentTool::class)->orderBy('name');
    }
}
