<?php

namespace App\Domains\AgentRuntime\DTOs;

/**
 * What happened when a customer answered a website action that was waiting for their confirmation.
 */
class WebsiteActionOutcome
{
    /**
     * @param  string  $reply  Text to send the customer.
     * @param  ?string  $handoverReason  Set when staff must take over instead.
     * @param  bool  $completed  Whether the website confirmed the change.
     */
    public function __construct(
        public string $reply,
        public ?string $handoverReason = null,
        public bool $completed = false,
    ) {}
}
