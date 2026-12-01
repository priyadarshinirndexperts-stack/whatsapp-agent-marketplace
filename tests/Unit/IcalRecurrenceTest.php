<?php

namespace Tests\Unit;

use App\Domains\Integrations\Exceptions\CalendarUnavailableException;
use App\Domains\Integrations\Services\IcalRecurrence;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IcalRecurrenceTest extends TestCase
{
    /**
     * The series starts on Monday 2026-11-02 at 13:00.
     */
    #[DataProvider('rules')]
    public function test_it_finds_whether_a_repeating_event_falls_on_a_date(string $rule, string $date, bool $expected): void
    {
        $day = CarbonImmutable::parse($date, 'Asia/Kolkata');

        $occurrences = (new IcalRecurrence)->occurrencesOverlapping(
            $rule,
            CarbonImmutable::parse('2026-11-02 13:00', 'Asia/Kolkata'),
            3600,
            $day,
            $day->addDay(),
        );

        $this->assertSame($expected ? ["{$date} 13:00"] : [], array_map(
            fn (CarbonImmutable $occurrence): string => $occurrence->format('Y-m-d H:i'),
            $occurrences,
        ));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function rules(): array
    {
        return [
            'daily' => ['FREQ=DAILY', '2026-12-15', true],
            'every other day, on' => ['FREQ=DAILY;INTERVAL=2', '2026-11-04', true],
            'every other day, off' => ['FREQ=DAILY;INTERVAL=2', '2026-11-05', false],
            'weekly keeps the weekday' => ['FREQ=WEEKLY', '2026-12-07', true],
            'weekly skips other days' => ['FREQ=WEEKLY', '2026-12-08', false],
            'weekly on listed days' => ['FREQ=WEEKLY;BYDAY=MO,WE,FR', '2026-12-09', true],
            'fortnightly, off week' => ['FREQ=WEEKLY;INTERVAL=2', '2026-11-09', false],
            'fortnightly, on week' => ['FREQ=WEEKLY;INTERVAL=2', '2026-11-16', true],
            'count includes the last one' => ['FREQ=WEEKLY;COUNT=3', '2026-11-16', true],
            'count has run out' => ['FREQ=WEEKLY;COUNT=3', '2026-11-23', false],
            'until has passed' => ['FREQ=WEEKLY;UNTIL=20261120T235959Z', '2026-11-23', false],
            'monthly by date' => ['FREQ=MONTHLY', '2026-12-02', true],
            'first Monday of the month' => ['FREQ=MONTHLY;BYDAY=1MO', '2026-12-07', true],
            'second Monday is not the first' => ['FREQ=MONTHLY;BYDAY=1MO', '2026-12-14', false],
            'last Friday of the month' => ['FREQ=MONTHLY;BYDAY=-1FR', '2026-12-25', true],
            'last weekday by position' => ['FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1', '2026-12-31', true],
            'last day of the month' => ['FREQ=MONTHLY;BYMONTHDAY=-1', '2026-11-30', true],
            'yearly' => ['FREQ=YEARLY', '2027-11-02', true],
        ];
    }

    public function test_an_unsupported_rule_is_an_error_rather_than_free_time(): void
    {
        $day = CarbonImmutable::parse('2026-12-01', 'UTC');

        $this->expectException(CalendarUnavailableException::class);

        (new IcalRecurrence)->occurrencesOverlapping('FREQ=HOURLY', $day->subDay(), 600, $day, $day->addDay());
    }
}
