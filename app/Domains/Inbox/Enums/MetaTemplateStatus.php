<?php

namespace App\Domains\Inbox\Enums;

enum MetaTemplateStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paused = 'paused';
    case Disabled = 'disabled';
    case Failed = 'failed';

    /**
     * Map a status string from the Meta Graph API or webhook (e.g. "APPROVED") onto this enum.
     */
    public static function fromMeta(string $metaStatus): ?self
    {
        return match (strtoupper(trim($metaStatus))) {
            'PENDING', 'IN_APPEAL', 'PENDING_DELETION' => self::Pending,
            'APPROVED', 'REINSTATED' => self::Approved,
            'REJECTED' => self::Rejected,
            'PAUSED', 'FLAGGED' => self::Paused,
            'DISABLED', 'DELETED', 'ARCHIVED' => self::Disabled,
            default => null,
        };
    }

    /**
     * Get the human-readable status label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for Meta approval',
            self::Approved => 'Approved by Meta',
            self::Rejected => 'Rejected by Meta',
            self::Paused => 'Paused by Meta',
            self::Disabled => 'Disabled by Meta',
            self::Failed => 'Not submitted',
        };
    }

    /**
     * Tailwind classes for the status badge.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-100 text-amber-800',
            self::Approved => 'bg-emerald-100 text-emerald-800',
            self::Rejected, self::Failed => 'bg-rose-100 text-rose-800',
            self::Paused, self::Disabled => 'bg-slate-200 text-slate-700',
        };
    }

    /**
     * Whether the client can edit and send the template to Meta again.
     */
    public function canResubmit(): bool
    {
        return in_array($this, [self::Rejected, self::Paused, self::Failed], true);
    }
}
