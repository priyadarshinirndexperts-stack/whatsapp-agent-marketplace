<?php

namespace App\Domains\Integrations\Enums;

enum ToolKind: string
{
    case Read = 'read';
    case Change = 'change';
    case Booking = 'booking';

    /**
     * Get the label shown to the client.
     */
    public function label(): string
    {
        return match ($this) {
            self::Read => 'Reads information',
            self::Change => 'Changes data (customer confirms first)',
            self::Booking => 'Makes a booking (confirmed, calendar checked)',
        };
    }

    public function needsConfirmation(): bool
    {
        return $this !== self::Read;
    }
}
