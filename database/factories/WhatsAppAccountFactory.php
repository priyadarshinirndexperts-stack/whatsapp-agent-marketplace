<?php

namespace Database\Factories;

use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppAccount>
 */
class WhatsAppAccountFactory extends Factory
{
    protected $model = WhatsAppAccount::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'label' => 'Primary WhatsApp Line',
            'waba_id' => (string) fake()->numerify('##############'),
            'phone_number_id' => (string) fake()->unique()->numerify('###############'),
            'display_phone_number' => '+1 555 '.fake()->numerify('### ####'),
            'verified_name' => fake()->company(),
            'access_token' => 'EAAG_test_'.fake()->sha256(),
            'status' => WhatsAppAccountStatus::Connected,
            'last_verified_at' => now(),
            'metadata' => [],
        ];
    }

    /**
     * Mark the account as pending verification.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WhatsAppAccountStatus::Pending,
            'display_phone_number' => null,
            'verified_name' => null,
            'last_verified_at' => null,
        ]);
    }
}
