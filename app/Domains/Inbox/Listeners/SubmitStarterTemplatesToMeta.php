<?php

namespace App\Domains\Inbox\Listeners;

use App\Domains\Inbox\Services\MetaTemplateSubmissionService;
use App\Domains\WhatsApp\Events\WhatsAppAccountConnected;
use Illuminate\Contracts\Queue\ShouldQueue;

class SubmitStarterTemplatesToMeta implements ShouldQueue
{
    /**
     * Create the event listener.
     */
    public function __construct(private MetaTemplateSubmissionService $submissions) {}

    /**
     * Send the workspace's not-yet-submitted WhatsApp templates to Meta once a number is connected.
     */
    public function handle(WhatsAppAccountConnected $event): void
    {
        $this->submissions->submitPendingForAccount($event->whatsappAccount);
    }
}
