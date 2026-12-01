<?php

namespace App\Domains\Integrations\Enums;

enum IntegrationStatus: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case Error = 'error';

    /**
     * Get the human-readable status label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Connected',
            self::Disconnected => 'Disconnected',
            self::Error => 'Error',
        };
    }
}
