<?php

namespace App\Domains\WhatsApp\Events;

use Illuminate\Foundation\Events\Dispatchable;

class WhatsAppTemplateStatusUpdated
{
    use Dispatchable;

    /**
     * Create a new event instance.
     *
     * @param  array<string, mixed>  $value  The "message_template_status_update" change value from Meta.
     */
    public function __construct(
        public string $wabaId,
        public array $value,
    ) {}
}
