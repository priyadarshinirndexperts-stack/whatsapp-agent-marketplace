<?php

namespace App\Domains\Inbox\Enums;

enum LeadTemperature: string
{
    case Hot = 'hot';
    case Warm = 'warm';
    case Cold = 'cold';

    /**
     * Get the human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Hot => 'Hot lead',
            self::Warm => 'Warm lead',
            self::Cold => 'New lead',
        };
    }

    /**
     * Short explanation shown next to the badge.
     */
    public function description(): string
    {
        return match ($this) {
            self::Hot => 'Qualified and planning to buy or move within about 3 months.',
            self::Warm => 'Qualified (buy or rent, area, and budget known), timeline later or unknown.',
            self::Cold => 'Still being qualified.',
        };
    }

    /**
     * Tailwind classes for the badge.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Hot => 'bg-rose-100 text-rose-800',
            self::Warm => 'bg-amber-100 text-amber-800',
            self::Cold => 'bg-slate-100 text-slate-600',
        };
    }
}
