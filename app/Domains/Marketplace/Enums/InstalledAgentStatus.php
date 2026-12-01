<?php

namespace App\Domains\Marketplace\Enums;

enum InstalledAgentStatus: string
{
    case Draft = 'draft';
    case Testing = 'testing';
    case Active = 'active';
    case Paused = 'paused';

    /**
     * Get the display label for the agent status.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Setup In Progress',
            self::Testing => 'Testing',
            self::Active => 'Active',
            self::Paused => 'Paused',
        };
    }
}
