<?php

namespace App\Domains\Inbox\Listeners;

use App\Domains\Inbox\Models\Message;
use App\Domains\WhatsApp\Events\WhatsAppMessageStatusUpdated;
use Illuminate\Contracts\Queue\ShouldQueue;

class HandleWhatsAppMessageStatusUpdated implements ShouldQueue
{
    /**
     * Sync Meta delivery/read status updates onto stored Inbox messages.
     */
    public function handle(WhatsAppMessageStatusUpdated $event): void
    {
        $wamid = (string) ($event->status['id'] ?? '');
        $status = (string) ($event->status['status'] ?? '');

        if ($wamid === '' || $status === '') {
            return;
        }

        Message::query()
            ->where('wamid', $wamid)
            ->update(['delivery_status' => $status]);
    }
}
