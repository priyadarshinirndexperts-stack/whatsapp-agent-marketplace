<?php

namespace Tests;

use App\Domains\Integrations\Services\BookingRules;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FixedBookingRules;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // Tests opt in to vector search, whatever key the local .env holds.
        config(['ai.embeddings.api_key' => '']);

        $this->app->bind(BookingRules::class, FixedBookingRules::class);

        // A fixed Monday morning, so "tomorrow" is never a closed day whenever the suite runs.
        $this->travelTo('2026-11-30 08:00:00');
    }
}
