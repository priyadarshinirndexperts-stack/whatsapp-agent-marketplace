<?php

namespace App\Domains\Integrations\Enums;

enum AppointmentStatus: string
{
    case PendingApproval = 'pending_approval';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    /**
     * Get the human-readable appointment status label.
     */
    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Pending Staff Approval',
            self::Confirmed => 'Confirmed',
            self::Cancelled => 'Cancelled',
        };
    }
}
