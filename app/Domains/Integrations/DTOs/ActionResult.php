<?php

namespace App\Domains\Integrations\DTOs;

class ActionResult
{
    /**
     * Create a verified external action result.
     *
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public bool $succeeded,
        public ?string $externalRef,
        public string $message,
        public array $data = [],
    ) {}
}
