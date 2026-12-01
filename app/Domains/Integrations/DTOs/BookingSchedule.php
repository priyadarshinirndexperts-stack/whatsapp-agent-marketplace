<?php

namespace App\Domains\Integrations\DTOs;

use Carbon\CarbonImmutable;

/**
 * When a workspace accepts bookings, as read from its approved business data.
 */
class BookingSchedule
{
    /** @var array<int, string> ISO weekday number => name. */
    public const DAY_NAMES = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    public const DEFAULT_SLOT_MINUTES = 30;

    public const MAX_ADVANCE_DAYS = 90;

    /**
     * @param  array<int, array{0: string, 1: string}>  $hours  ISO weekday number => [opens, closes] as HH:MM.
     */
    public function __construct(
        public array $hours,
        public ?string $breakStart = null,
        public ?string $breakEnd = null,
        public int $slotMinutes = self::DEFAULT_SLOT_MINUTES,
        public int $maxAdvanceDays = self::MAX_ADVANCE_DAYS,
    ) {}

    public function isOpenOn(CarbonImmutable $date): bool
    {
        return isset($this->hours[$date->dayOfWeekIso]);
    }

    /**
     * Start times that can be booked on a date.
     *
     * @return array<int, string>
     */
    public function slotsOn(CarbonImmutable $date): array
    {
        if (! $this->isOpenOn($date)) {
            return [];
        }

        [$opens, $closes] = $this->hours[$date->dayOfWeekIso];
        $slots = [];
        $close = $this->minutes($closes);
        $breakStart = $this->breakStart !== null ? $this->minutes($this->breakStart) : null;
        $breakEnd = $this->breakEnd !== null ? $this->minutes($this->breakEnd) : null;
        $start = $this->minutes($opens);

        while ($start + $this->slotMinutes <= $close) {
            if ($breakStart !== null && $breakEnd !== null
                && $start < $breakEnd && $breakStart < $start + $this->slotMinutes) {
                $start = $breakEnd;

                continue;
            }

            $slots[] = sprintf('%02d:%02d', intdiv($start, 60), $start % 60);
            $start += $this->slotMinutes;
        }

        return $slots;
    }

    /**
     * One line such as "Mon, Tue 09:00-18:00; Sat 09:00-13:00".
     */
    public function describe(): string
    {
        $daysByHours = [];

        foreach ($this->hours as $day => [$opens, $closes]) {
            $daysByHours["{$opens}-{$closes}"][] = substr(self::DAY_NAMES[$day], 0, 3);
        }

        $parts = [];

        foreach ($daysByHours as $hours => $days) {
            $parts[] = implode(', ', $days)." {$hours}";
        }

        $break = $this->breakStart !== null && $this->breakEnd !== null ? ", break {$this->breakStart}-{$this->breakEnd}" : '';

        return implode('; ', $parts)."{$break}, {$this->slotMinutes}-minute appointments";
    }

    private function minutes(string $time): int
    {
        [$hour, $minute] = explode(':', $time);

        return ((int) $hour * 60) + (int) $minute;
    }
}
