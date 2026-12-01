<?php

namespace App\Domains\AgentRuntime\Models;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'business_id',
    'installed_agent_id',
    'session_id',
    'contact_phone',
    'task_key',
    'status',
    'collected_data',
    'verified_external_ref',
    'outcome_summary',
])]
class AgentTaskRun extends Model
{
    protected $table = 'agent_task_runs';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskRunStatus::class,
            'collected_data' => 'array',
        ];
    }

    /**
     * Business workspace for this task execution.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Installed agent running this task.
     */
    public function installedAgent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class, 'installed_agent_id');
    }

    /**
     * Individual execution steps recorded for this task run.
     */
    public function steps(): HasMany
    {
        return $this->hasMany(AgentTaskStep::class, 'task_run_id');
    }
}
