<?php

namespace App\Domains\WhatsApp\Events;

use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WhatsAppMessageReceived
{
    use Dispatchable;
    use SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>|null  $contact
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public WhatsAppWebhookEvent $webhookEvent,
        public ?WhatsAppAccount $whatsappAccount,
        public array $message,
        public ?array $contact = null,
        public array $metadata = [],
    ) {}
}
