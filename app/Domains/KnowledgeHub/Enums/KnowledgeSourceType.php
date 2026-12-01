<?php

namespace App\Domains\KnowledgeHub\Enums;

enum KnowledgeSourceType: string
{
    case Faq = 'faq';
    case Service = 'service';
    case Policy = 'policy';
    case Document = 'document';
    case Website = 'website';
    case Listing = 'listing';

    /**
     * Get a human-readable label for the source type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Faq => 'FAQ',
            self::Service => 'Service / Pricing',
            self::Policy => 'Policy / Hours',
            self::Document => 'Document',
            self::Website => 'Website Page',
            self::Listing => 'Property Listing',
        };
    }
}
