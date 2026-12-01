<?php

namespace App\Domains\Inbox\Services;

use App\Domains\Inbox\Enums\LeadTemperature;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Marketplace\Models\InstalledAgent;
use Illuminate\Support\Str;

class LeadQualificationService
{
    public const INDUSTRY = 'Real Estate';

    /**
     * Lead fields the agent collects, with the label shown to staff.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'intent' => 'Buy or rent',
        'property_type' => 'Property type',
        'area' => 'Preferred area',
        'budget' => 'Budget',
        'bedrooms' => 'Bedrooms',
        'timeline' => 'Timeline',
    ];

    /**
     * Fields that must be known before a lead counts as qualified.
     *
     * @var array<int, string>
     */
    public const QUALIFYING_FIELDS = ['intent', 'area', 'budget'];

    private const MAX_FIELD_LENGTH = 120;

    /**
     * Whether this agent should qualify leads (real estate agents, unless the workspace turned it off).
     */
    public function isEnabledFor(InstalledAgent $agent): bool
    {
        if ($agent->isCustom()) {
            return false;
        }

        $agent->loadMissing(['business', 'template']);

        $isRealEstate = $agent->template?->industry === self::INDUSTRY || $agent->business?->industry === self::INDUSTRY;

        return $isRealEstate && (bool) data_get($agent->config, 'permitted_actions.qualify_leads', true);
    }

    /**
     * Whether hot leads should be handed to a human advisor (on by default for real estate agents).
     */
    public function handsOverHotLeads(InstalledAgent $agent): bool
    {
        return $this->isEnabledFor($agent) && (bool) data_get($agent->config, 'permitted_actions.handover_hot_leads', true);
    }

    /**
     * Merge newly reported details over the known ones, keeping only clean, known fields.
     *
     * The model reports what the customer said; empty values never erase something already known.
     *
     * @param  array<string, mixed>  $known
     * @return array<string, string>
     */
    public function merge(array $known, mixed $reported): array
    {
        $details = $this->clean($known);

        if (! is_array($reported)) {
            return $details;
        }

        foreach ($this->clean($reported) as $field => $value) {
            $details[$field] = $value;
        }

        return $details;
    }

    /**
     * Score a lead: hot when qualified and buying or moving within about 3 months, warm when qualified.
     *
     * @param  array<string, string>  $details
     */
    public function temperature(array $details): LeadTemperature
    {
        if (! $this->isQualified($details)) {
            return LeadTemperature::Cold;
        }

        return $this->isSoon($details['timeline'] ?? '') ? LeadTemperature::Hot : LeadTemperature::Warm;
    }

    /**
     * @param  array<string, string>  $details
     */
    public function isQualified(array $details): bool
    {
        foreach (self::QUALIFYING_FIELDS as $field) {
            if (($details[$field] ?? '') === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Labels of the details still unknown, used to steer the next question.
     *
     * @param  array<string, string>  $details
     * @return array<int, string>
     */
    public function missingFields(array $details): array
    {
        return array_values(array_filter(
            array_keys(self::FIELDS),
            fn (string $field): bool => ($details[$field] ?? '') === '',
        ));
    }

    /**
     * One-line summary for staff, e.g. "Buy · Apartment · 2 BHK · Indiranagar · Budget: 80L-1Cr · Timeline: next month".
     *
     * @param  array<string, string>  $details
     */
    public function summary(array $details): string
    {
        $parts = array_filter([
            isset($details['intent']) ? Str::ucfirst($details['intent']) : null,
            isset($details['property_type']) ? Str::ucfirst($details['property_type']) : null,
            $details['bedrooms'] ?? null,
            $details['area'] ?? null,
            isset($details['budget']) ? "Budget: {$details['budget']}" : null,
            isset($details['timeline']) ? "Timeline: {$details['timeline']}" : null,
        ]);

        return $parts === [] ? 'No details yet' : implode(' · ', $parts);
    }

    /**
     * Save the lead on the contact and report whether it just became qualified or hot.
     *
     * @param  array<string, string>  $details
     * @return array{temperature: LeadTemperature, became_qualified: bool, became_hot: bool}
     */
    public function saveToContact(Contact $contact, array $details): array
    {
        $metadata = is_array($contact->metadata) ? $contact->metadata : [];
        $previous = is_array($metadata['lead'] ?? null) ? $metadata['lead'] : [];
        $previousTemperature = LeadTemperature::tryFrom((string) ($previous['temperature'] ?? '')) ?? LeadTemperature::Cold;

        $temperature = $this->temperature($details);
        $wasQualified = $previousTemperature !== LeadTemperature::Cold;

        $metadata['lead'] = [
            'details' => $details,
            'temperature' => $temperature->value,
            'qualified_at' => $previous['qualified_at'] ?? ($temperature !== LeadTemperature::Cold ? now()->toIso8601String() : null),
            'updated_at' => now()->toIso8601String(),
        ];
        $metadata['crm_stage'] = match ($temperature) {
            LeadTemperature::Hot => 'hot',
            LeadTemperature::Warm => 'qualified',
            LeadTemperature::Cold => $metadata['crm_stage'] ?? 'new',
        };

        $contact->update(['metadata' => $metadata]);

        return [
            'temperature' => $temperature,
            'became_qualified' => ! $wasQualified && $temperature !== LeadTemperature::Cold,
            'became_hot' => $previousTemperature !== LeadTemperature::Hot && $temperature === LeadTemperature::Hot,
        ];
    }

    /**
     * The lead details already saved on a contact.
     *
     * @return array<string, string>
     */
    public function detailsFor(Contact $contact): array
    {
        return $this->clean((array) data_get($contact->metadata, 'lead.details', []));
    }

    /**
     * Keep known fields with short, plain-text, non-placeholder values; normalise buy/rent.
     *
     * @param  array<mixed>  $values
     * @return array<string, string>
     */
    private function clean(array $values): array
    {
        $clean = [];

        foreach (array_keys(self::FIELDS) as $field) {
            $value = $values[$field] ?? null;

            if (! is_scalar($value)) {
                continue;
            }

            $text = Str::limit(trim(strip_tags((string) $value)), self::MAX_FIELD_LENGTH, '');

            if ($text === '' || in_array(Str::lower($text), ['null', 'none', 'unknown', 'n/a', 'not sure yet', '-'], true)) {
                continue;
            }

            if ($field === 'intent') {
                $lower = Str::lower($text);
                $text = match (true) {
                    Str::contains($lower, ['rent', 'lease', 'tenant']) => 'rent',
                    Str::contains($lower, ['buy', 'purchase', 'own', 'invest']) => 'buy',
                    default => '',
                };

                if ($text === '') {
                    continue;
                }
            }

            $clean[$field] = $text;
        }

        return $clean;
    }

    /**
     * Whether a timeline means within roughly the next 3 months.
     */
    private function isSoon(string $timeline): bool
    {
        $lower = Str::lower($timeline);

        if ($lower === '' || preg_match('/\b(not sure|not now|exploring|just looking|years?)\b/', $lower) === 1) {
            return false;
        }

        if (preg_match('/\b(immediate(ly)?|asap|urgent(ly)?|right away|now|today|this week|next week|this month|next month|weeks?|days?)\b/', $lower) === 1) {
            return true;
        }

        if (preg_match_all('/(\d+)\s*(?:-|to)?\s*(\d+)?\s*months?/', $lower, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $upper = isset($match[2]) && $match[2] !== '' ? (int) $match[2] : (int) $match[1];

                if ($upper <= 3) {
                    return true;
                }
            }

            return false;
        }

        return Str::contains($lower, ['one month', 'two months', 'three months', 'a month', 'couple of months', 'few weeks']);
    }
}
