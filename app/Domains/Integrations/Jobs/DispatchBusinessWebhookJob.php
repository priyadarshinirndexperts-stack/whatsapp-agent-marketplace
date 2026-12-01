<?php

namespace App\Domains\Integrations\Jobs;

use App\Domains\Integrations\Services\WebsiteIntegrationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class DispatchBusinessWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    /**
     * Create a new outbound webhook delivery job instance.
     *
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $businessId,
        public string $event,
        public array $payload,
    ) {}

    /**
     * Deliver the signed webhook event to the client's configured endpoint.
     */
    public function handle(WebsiteIntegrationService $service): void
    {
        $result = $service->deliverWebhookPayload($this->businessId, $this->event, $this->payload);

        if (! $result['ok'] && ($result['status'] === null || $result['status'] >= 500)) {
            throw new RuntimeException($result['message']);
        }
    }
}
