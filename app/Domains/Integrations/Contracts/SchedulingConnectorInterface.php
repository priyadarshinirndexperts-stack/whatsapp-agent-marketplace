<?php

namespace App\Domains\Integrations\Contracts;

use App\Domains\Integrations\DTOs\ActionResult;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;

interface SchedulingConnectorInterface
{
    /**
     * Check open appointment slots for a given business and date.
     */
    public function checkAvailability(Business $business, string $date): ActionResult;

    /**
     * Create a booking and return a verified external reference on success.
     *
     * @param  array{patient_name?: string, patient_phone?: string, service_name?: string, scheduled_date?: string, scheduled_time?: string, notes?: string}  $details
     */
    public function createBooking(Business $business, InstalledAgent $agent, array $details): ActionResult;
}
