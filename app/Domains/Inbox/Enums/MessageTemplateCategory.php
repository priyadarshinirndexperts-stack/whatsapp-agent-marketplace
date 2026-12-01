<?php

namespace App\Domains\Inbox\Enums;

enum MessageTemplateCategory: string
{
    case QuickReply = 'quick_reply';
    case WhatsAppTemplate = 'whatsapp_template';
    case WidgetGreeting = 'widget_greeting';

    /**
     * Get the human-readable template category label.
     */
    public function label(): string
    {
        return match ($this) {
            self::QuickReply => 'Team Inbox Quick Reply',
            self::WhatsAppTemplate => '24h Meta Template',
            self::WidgetGreeting => 'Website Greeting',
        };
    }

    /**
     * Short helper description shown in the Message Templates UI.
     */
    public function description(): string
    {
        return match ($this) {
            self::QuickReply => '1-click staff replies inside open 24h Team Inbox conversations.',
            self::WhatsAppTemplate => 'Approved WhatsApp template names for messaging after the 24h window closes.',
            self::WidgetGreeting => 'Pre-filled visitor message when someone clicks your website WhatsApp button.',
        };
    }
}
