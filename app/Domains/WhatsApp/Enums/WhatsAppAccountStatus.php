<?php

namespace App\Domains\WhatsApp\Enums;

enum WhatsAppAccountStatus: string
{
    case Pending = 'pending';
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case Error = 'error';

    /**
     * Get a human-readable label for display.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Verification',
            self::Connected => 'Connected',
            self::Disconnected => 'Disconnected',
            self::Error => 'Connection Error',
        };
    }
}
