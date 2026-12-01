<?php

namespace App\Domains\Inbox\Listeners;

use App\Domains\Inbox\Services\MetaTemplateSubmissionService;
use App\Domains\WhatsApp\Events\WhatsAppTemplateStatusUpdated;

class HandleWhatsAppTemplateStatusUpdated
{
    /**
     * Create the event listener.
     */
    public function __construct(private MetaTemplateSubmissionService $submissions) {}

    /**
     * Record Meta's approval, rejection, or pause decision on the matching workspace templates.
     */
    public function handle(WhatsAppTemplateStatusUpdated $event): void
    {
        $this->submissions->applyStatusUpdate($event->wabaId, $event->value);
    }
}
