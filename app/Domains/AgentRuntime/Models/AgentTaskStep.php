<?php

namespace App\Domains\AgentRuntime\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'task_run_id',
    'step_key',
    'status',
    'request_payload',
    'confirmation_payload',
])]
class AgentTaskStep extends Model
{
    protected $table = 'agent_task_steps';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'confirmation_payload' => 'array',
        ];
    }

    /**
     * Parent task run.
     */
    public function taskRun(): BelongsTo
    {
        return $this->belongsTo(AgentTaskRun::class, 'task_run_id');
    }
}
