<?php

namespace Database\Factories;

use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeVersion>
 */
class KnowledgeVersionFactory extends Factory
{
    protected $model = KnowledgeVersion::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'knowledge_source_id' => KnowledgeSource::factory(),
            'version' => 1,
            'content' => fake()->paragraph(),
            'metadata' => [],
            'is_approved' => true,
            'approved_by' => null,
            'approved_at' => now(),
        ];
    }

    /**
     * Create an unapproved draft version.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_approved' => false,
            'approved_by' => null,
            'approved_at' => null,
        ]);
    }
}
