<?php

namespace App\Domains\AgentRuntime\Enums;

enum TaskRunStatus: string
{
    case InProgress = 'in_progress';
    case PendingApproval = 'pending_approval';
    case Completed = 'completed';
    case Failed = 'failed';
    case Escalated = 'escalated';

    /**
     * Get the human-readable task run status label.
     */
    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In Progress',
            self::PendingApproval => 'Pending Staff Approval',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::Escalated => 'Escalated to Staff',
        };
    }
}
