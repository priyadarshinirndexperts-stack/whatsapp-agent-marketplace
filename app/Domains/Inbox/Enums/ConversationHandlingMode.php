<?php

namespace App\Domains\Inbox\Enums;

enum ConversationHandlingMode: string
{
    case Ai = 'ai';
    case Human = 'human';
    case Paused = 'paused';

    /**
     * Get the human-readable handling label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Ai => 'AI Handling',
            self::Human => 'Human Handling',
            self::Paused => 'AI Paused',
        };
    }
}
