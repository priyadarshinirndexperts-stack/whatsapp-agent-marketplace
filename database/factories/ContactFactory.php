<?php

namespace Database\Factories;

use App\Domains\Inbox\Models\Contact;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $waId = '1555'.fake()->numerify('#######');

        return [
            'business_id' => Business::factory(),
            'wa_id' => $waId,
            'phone' => '+'.$waId,
            'name' => fake()->name(),
            'opt_in_status' => 'opted_in',
            'opted_out_at' => null,
            'last_inbound_at' => now(),
            'metadata' => [],
        ];
    }
}
