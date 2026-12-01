<?php

namespace Database\Factories;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeSource>
 */
class KnowledgeSourceFactory extends Factory
{
    protected $model = KnowledgeSource::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'type' => KnowledgeSourceType::Faq,
            'title' => fake()->sentence(4),
            'is_shared' => true,
            'last_verified_at' => now(),
        ];
    }
}
