<?php

namespace App\Domains\Inbox\Exceptions;

use RuntimeException;

class ApprovalAlreadyReviewedException extends RuntimeException
{
    /**
     * Raised when staff try to approve or reject a request that is no longer pending.
     */
    public static function forStatus(string $statusLabel): self
    {
        return new self("This request was already {$statusLabel}. Refresh to see its current state.");
    }
}
