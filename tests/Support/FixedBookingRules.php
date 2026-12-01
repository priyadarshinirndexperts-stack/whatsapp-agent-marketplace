<?php

namespace Tests\Support;

use App\Domains\Integrations\DTOs\BookingSchedule;
use App\Domains\Integrations\Services\BookingRules;
use App\Models\Business;

/**
 * Known opening hours for tests that are about something other than how hours are found.
 */
class FixedBookingRules extends BookingRules
{
    public function hasRequiredCalendar(Business $business): bool
    {
        return true;
    }

    public function status(Business $business): array
    {
        $realEstate = $business->industry === 'Real Estate';
        $hours = array_fill_keys($realEstate ? range(1, 7) : range(1, 6), $realEstate ? ['10:00', '18:00'] : ['09:00', '18:00']);

        return [
            'state' => self::READY,
            'schedule' => new BookingSchedule($hours, slotMinutes: $realEstate ? 60 : 30),
            'sources' => [],
        ];
    }
}
