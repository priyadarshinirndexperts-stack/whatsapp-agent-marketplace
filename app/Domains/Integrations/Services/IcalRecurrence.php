<?php

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Exceptions\CalendarUnavailableException;
use Carbon\CarbonImmutable;

/**
 * Expands an iCal RRULE into the occurrences that overlap a time window.
 *
 * Supports DAILY, WEEKLY, MONTHLY and YEARLY rules with INTERVAL, COUNT, UNTIL, WKST, BYDAY, BYMONTHDAY,
 * BYMONTH and BYSETPOS. Anything else raises an exception rather than silently showing the time as free.
 */
class IcalRecurrence
{
    private const SUPPORTED_PARTS = ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST', 'BYDAY', 'BYMONTHDAY', 'BYMONTH', 'BYSETPOS'];

    private const WEEKDAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    /** Upper bound on days walked when counting occurrences (about 100 years). */
    private const MAX_DAYS_WALKED = 36600;

    /**
     * Start times of the occurrences that overlap [windowStart, windowEnd).
     *
     * @return array<int, CarbonImmutable>
     *
     * @throws CalendarUnavailableException
     */
    public function occurrencesOverlapping(
        string $rule,
        CarbonImmutable $start,
        int $durationSeconds,
        CarbonImmutable $windowStart,
        CarbonImmutable $windowEnd,
    ): array {
        $parts = $this->parseRule($rule);
        $until = isset($parts['UNTIL']) ? $this->parseUntil($parts['UNTIL'], $start) : null;

        $earliestStart = $windowStart->subSeconds($durationSeconds);

        if ($until !== null && $until->lessThan($earliestStart)) {
            return [];
        }

        $unsupported = array_diff(array_keys($parts), self::SUPPORTED_PARTS);

        if ($unsupported !== [] || ! in_array($parts['FREQ'] ?? '', ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
            throw new CalendarUnavailableException("Unsupported calendar repeat rule: {$rule}");
        }

        $count = isset($parts['COUNT']) ? (int) $parts['COUNT'] : null;
        $startDay = $start->startOfDay();
        $lastDay = $windowEnd->setTimezone($start->getTimezone())->startOfDay();

        // COUNT needs every occurrence since the first one; otherwise only the window has to be checked.
        $day = $startDay;

        if ($count === null) {
            $firstRelevant = $earliestStart->setTimezone($start->getTimezone())->startOfDay();
            $day = $firstRelevant->greaterThan($startDay) ? $firstRelevant : $startDay;
        }

        $occurrences = [];
        $seen = 0;

        for ($walked = 0; $day->lessThanOrEqualTo($lastDay) && $walked < self::MAX_DAYS_WALKED; $walked++, $day = $day->addDay()) {
            if (! $this->matches($parts, $startDay, $day)) {
                continue;
            }

            $occurrence = $day->setTime($start->hour, $start->minute, $start->second);

            if ($until !== null && $occurrence->greaterThan($until)) {
                break;
            }

            if ($count !== null && ++$seen > $count) {
                break;
            }

            if ($occurrence->lessThan($windowEnd) && $occurrence->addSeconds($durationSeconds)->greaterThan($windowStart)) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * @return array<string, string>
     */
    private function parseRule(string $rule): array
    {
        $parts = [];

        foreach (explode(';', strtoupper(trim($rule))) as $piece) {
            [$key, $value] = array_pad(explode('=', $piece, 2), 2, '');

            if ($key !== '' && $value !== '') {
                $parts[$key] = $value;
            }
        }

        return $parts;
    }

    private function parseUntil(string $until, CarbonImmutable $start): CarbonImmutable
    {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})(Z)?)?$/', $until, $m) !== 1) {
            throw new CalendarUnavailableException("Unreadable calendar repeat end date: {$until}");
        }

        $timezone = ($m[7] ?? '') === 'Z' ? 'UTC' : $start->getTimezone();

        return CarbonImmutable::create(
            (int) $m[1],
            (int) $m[2],
            (int) $m[3],
            isset($m[4]) ? (int) $m[4] : 23,
            isset($m[5]) ? (int) $m[5] : 59,
            isset($m[6]) ? (int) $m[6] : 59,
            $timezone,
        );
    }

    /**
     * Whether the rule produces an occurrence on the given day.
     *
     * @param  array<string, string>  $parts
     */
    private function matches(array $parts, CarbonImmutable $startDay, CarbonImmutable $day): bool
    {
        $interval = max(1, (int) ($parts['INTERVAL'] ?? 1));
        $byDay = isset($parts['BYDAY']) ? explode(',', $parts['BYDAY']) : [];
        $byMonthDay = isset($parts['BYMONTHDAY']) ? array_map('intval', explode(',', $parts['BYMONTHDAY'])) : [];
        $byMonth = isset($parts['BYMONTH']) ? array_map('intval', explode(',', $parts['BYMONTH'])) : [];

        if ($byMonth !== [] && ! in_array($day->month, $byMonth, true)) {
            return false;
        }

        switch ($parts['FREQ']) {
            case 'DAILY':
                return (int) round($startDay->diffInDays($day)) % $interval === 0
                    && ($byDay === [] || $this->matchesWeekday($byDay, $day, false))
                    && ($byMonthDay === [] || $this->matchesMonthDay($byMonthDay, $day));

            case 'WEEKLY':
                $weekStart = self::WEEKDAYS[$parts['WKST'] ?? 'MO'] ?? 1;
                $weeks = (int) round($this->startOfWeek($startDay, $weekStart)->diffInDays($this->startOfWeek($day, $weekStart)) / 7);

                return $weeks % $interval === 0
                    && ($byDay === [] ? $day->dayOfWeekIso === $startDay->dayOfWeekIso : $this->matchesWeekday($byDay, $day, false));

            case 'MONTHLY':
                $months = (($day->year - $startDay->year) * 12) + ($day->month - $startDay->month);

                return $months % $interval === 0 && $this->matchesWithinMonth($parts, $byDay, $byMonthDay, $startDay, $day);

            default:
                return ($day->year - $startDay->year) % $interval === 0
                    && ($byMonth !== [] || $day->month === $startDay->month)
                    && $this->matchesWithinMonth($parts, $byDay, $byMonthDay, $startDay, $day);
        }
    }

    /**
     * Day selection for monthly and yearly rules.
     *
     * @param  array<string, string>  $parts
     * @param  array<int, string>  $byDay
     * @param  array<int, int>  $byMonthDay
     */
    private function matchesWithinMonth(array $parts, array $byDay, array $byMonthDay, CarbonImmutable $startDay, CarbonImmutable $day): bool
    {
        if ($byDay === [] && $byMonthDay === []) {
            return $day->day === $startDay->day;
        }

        if ($byMonthDay !== [] && ! $this->matchesMonthDay($byMonthDay, $day)) {
            return false;
        }

        if ($byDay !== [] && ! $this->matchesWeekday($byDay, $day, true)) {
            return false;
        }

        if (! isset($parts['BYSETPOS'])) {
            return true;
        }

        // BYSETPOS picks the Nth (or Nth from last) day among those matching in this month.
        $candidates = [];

        for ($date = $day->startOfMonth(); $date->month === $day->month; $date = $date->addDay()) {
            if (($byDay === [] || $this->matchesWeekday($byDay, $date, true))
                && ($byMonthDay === [] || $this->matchesMonthDay($byMonthDay, $date))) {
                $candidates[] = $date->day;
            }
        }

        foreach (array_map('intval', explode(',', $parts['BYSETPOS'])) as $position) {
            $index = $position > 0 ? $position - 1 : count($candidates) + $position;

            if (($candidates[$index] ?? null) === $day->day) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $byDay  Entries such as "MO", "2TU" or "-1FR".
     */
    private function matchesWeekday(array $byDay, CarbonImmutable $day, bool $allowOrdinal): bool
    {
        foreach ($byDay as $entry) {
            if (preg_match('/^([+-]?\d+)?(MO|TU|WE|TH|FR|SA|SU)$/', trim($entry), $m) !== 1) {
                throw new CalendarUnavailableException("Unreadable calendar repeat day: {$entry}");
            }

            if (self::WEEKDAYS[$m[2]] !== $day->dayOfWeekIso) {
                continue;
            }

            $ordinal = (int) ($m[1] ?? 0);

            if ($ordinal === 0) {
                return true;
            }

            if (! $allowOrdinal) {
                throw new CalendarUnavailableException("Unsupported calendar repeat day: {$entry}");
            }

            $fromStart = intdiv($day->day - 1, 7) + 1;
            $fromEnd = -(intdiv($day->daysInMonth - $day->day, 7) + 1);

            if ($ordinal === $fromStart || $ordinal === $fromEnd) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, int>  $byMonthDay
     */
    private function matchesMonthDay(array $byMonthDay, CarbonImmutable $day): bool
    {
        return in_array($day->day, $byMonthDay, true)
            || in_array($day->day - $day->daysInMonth - 1, $byMonthDay, true);
    }

    private function startOfWeek(CarbonImmutable $day, int $weekStart): CarbonImmutable
    {
        return $day->subDays(($day->dayOfWeekIso - $weekStart + 7) % 7)->startOfDay()->setTimezone($day->getTimezone());
    }
}
