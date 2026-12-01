<?php

namespace App\Domains\KnowledgeHub\Enums;

enum KnowledgeAlertType: string
{
    case Missing = 'missing';
    case Outdated = 'outdated';
    case Conflict = 'conflict';

    /**
     * Get a human-readable label for the alert type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Missing => 'Missing Information',
            self::Outdated => 'Needs Review',
            self::Conflict => 'Conflicting Details',
        };
    }
}
