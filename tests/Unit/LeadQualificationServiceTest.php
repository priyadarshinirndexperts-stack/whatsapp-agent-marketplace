<?php

namespace Tests\Unit;

use App\Domains\Inbox\Enums\LeadTemperature;
use App\Domains\Inbox\Services\LeadQualificationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LeadQualificationServiceTest extends TestCase
{
    public function test_merge_keeps_known_fields_and_ignores_empty_or_placeholder_values(): void
    {
        $service = new LeadQualificationService;

        $merged = $service->merge(
            ['intent' => 'buy', 'area' => 'Indiranagar'],
            ['area' => null, 'budget' => '1-1.2 Cr', 'bedrooms' => 'unknown', 'timeline' => 'null', 'favourite_colour' => 'blue'],
        );

        $this->assertSame(['intent' => 'buy', 'area' => 'Indiranagar', 'budget' => '1-1.2 Cr'], $merged);
    }

    public function test_intent_is_normalised_to_buy_or_rent(): void
    {
        $service = new LeadQualificationService;

        $this->assertSame('buy', $service->merge([], ['intent' => 'Looking to purchase'])['intent']);
        $this->assertSame('rent', $service->merge([], ['intent' => 'Lease for 11 months'])['intent']);
        $this->assertArrayNotHasKey('intent', $service->merge([], ['intent' => 'maybe']));
    }

    public function test_merge_strips_markup_from_reported_values(): void
    {
        $merged = (new LeadQualificationService)->merge([], ['area' => '<b>Koramangala</b>']);

        $this->assertSame('Koramangala', $merged['area']);
    }

    public function test_lead_is_cold_until_intent_area_and_budget_are_known(): void
    {
        $service = new LeadQualificationService;

        $this->assertSame(LeadTemperature::Cold, $service->temperature(['intent' => 'buy', 'area' => 'Whitefield']));
        $this->assertSame(LeadTemperature::Warm, $service->temperature(['intent' => 'buy', 'area' => 'Whitefield', 'budget' => '80L']));
    }

    #[DataProvider('timelines')]
    public function test_qualified_leads_are_hot_only_when_buying_within_about_three_months(string $timeline, LeadTemperature $expected): void
    {
        $details = ['intent' => 'rent', 'area' => 'HSR Layout', 'budget' => '40k per month', 'timeline' => $timeline];

        $this->assertSame($expected, (new LeadQualificationService)->temperature($details));
    }

    /**
     * @return array<string, array{0: string, 1: LeadTemperature}>
     */
    public static function timelines(): array
    {
        return [
            'immediately' => ['Immediately', LeadTemperature::Hot],
            'next month' => ['next month', LeadTemperature::Hot],
            'in two weeks' => ['in two weeks', LeadTemperature::Hot],
            'within 2 months' => ['within 2 months', LeadTemperature::Hot],
            '1-3 months' => ['1-3 months', LeadTemperature::Hot],
            '6 months' => ['in 6 months', LeadTemperature::Warm],
            'next year' => ['next year', LeadTemperature::Warm],
            'just exploring' => ['just exploring', LeadTemperature::Warm],
            'unknown does not mean now' => ['unknown timeline', LeadTemperature::Warm],
            'not now' => ['not now', LeadTemperature::Warm],
            'Sunday is not a day count' => ['visit some Sunday', LeadTemperature::Warm],
        ];
    }

    public function test_summary_reads_naturally_for_staff(): void
    {
        $summary = (new LeadQualificationService)->summary([
            'intent' => 'buy',
            'property_type' => 'apartment',
            'bedrooms' => '3 BHK',
            'area' => 'Indiranagar',
            'budget' => '1.5 Cr',
            'timeline' => 'next month',
        ]);

        $this->assertSame('Buy · Apartment · 3 BHK · Indiranagar · Budget: 1.5 Cr · Timeline: next month', $summary);
    }
}
