<?php

namespace Database\Factories;

use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebsiteKnowledgeImport>
 */
class WebsiteKnowledgeImportFactory extends Factory
{
    protected $model = WebsiteKnowledgeImport::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'url' => 'https://example.com',
            'status' => WebsiteImportStatus::Queued,
        ];
    }

    /**
     * Indicate the import finished successfully.
     */
    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => WebsiteImportStatus::Completed,
            'completed_at' => now(),
        ]);
    }
}
