<?php

namespace App\Domains\Inbox\Models;

use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use App\Models\User;
use Database\Factories\ActionApprovalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'conversation_id',
    'installed_agent_id',
    'task_run_id',
    'appointment_id',
    'action_type',
    'summary',
    'payload',
    'status',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
])]
class ActionApproval extends Model
{
    /** @use HasFactory<ActionApprovalFactory> */
    use HasFactory;

    protected $table = 'action_approvals';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): ActionApprovalFactory
    {
        return ActionApprovalFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => ApprovalStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this approval request.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Conversation associated with this approval request.
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * Installed agent that proposed this action.
     */
    public function installedAgent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class, 'installed_agent_id');
    }

    /**
     * Task run linked to this approval.
     */
    public function taskRun(): BelongsTo
    {
        return $this->belongsTo(AgentTaskRun::class, 'task_run_id');
    }

    /**
     * Appointment waiting for staff confirmation.
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    /**
     * Staff member who reviewed the request.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
