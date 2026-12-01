<?php

namespace App\Domains\WhatsApp\Events;

use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WhatsAppMessageStatusUpdated
{
    use Dispatchable;
    use SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  array<string, mixed>  $status
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public WhatsAppWebhookEvent $webhookEvent,
        public ?WhatsAppAccount $whatsappAccount,
        public array $status,
        public array $metadata = [],
    ) {}
}
