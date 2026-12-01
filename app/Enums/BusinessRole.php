<?php

namespace App\Enums;

enum BusinessRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';

    /**
     * Get the human-readable label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Operator => 'Operator',
            self::Viewer => 'Viewer',
        };
    }

    /**
     * Determine whether this role can connect or modify WhatsApp accounts.
     */
    public function canManageWhatsApp(): bool
    {
        return match ($this) {
            self::Owner, self::Admin => true,
            self::Operator, self::Viewer => false,
        };
    }

    /**
     * Determine whether this role can install, configure, or manage AI agents and knowledge.
     */
    public function canManageAgents(): bool
    {
        return match ($this) {
            self::Owner, self::Admin => true,
            self::Operator, self::Viewer => false,
        };
    }

    /**
     * Determine whether this role can reply to chats, hand over, or approve bookings.
     */
    public function canOperateInbox(): bool
    {
        return match ($this) {
            self::Owner, self::Admin, self::Operator => true,
            self::Viewer => false,
        };
    }
}
