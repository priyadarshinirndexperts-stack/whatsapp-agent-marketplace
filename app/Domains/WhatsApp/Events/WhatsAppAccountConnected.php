<?php

namespace App\Domains\WhatsApp\Events;

use App\Domains\WhatsApp\Models\WhatsAppAccount;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WhatsAppAccountConnected
{
    use Dispatchable;
    use SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(public WhatsAppAccount $whatsappAccount) {}
}
