<?php

namespace Database\Factories;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageTemplate>
 */
class MessageTemplateFactory extends Factory
{
    protected $model = MessageTemplate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->words(2, true),
            'category' => MessageTemplateCategory::QuickReply,
            'industry' => 'Healthcare & Clinics',
            'language' => 'en_US',
            'body' => fake()->sentence(12),
            'is_active' => true,
            'is_prebuilt' => false,
        ];
    }

    /**
     * A Meta-reviewed WhatsApp template with a valid snake_case name and one placeholder.
     */
    public function whatsAppTemplate(): static
    {
        return $this->state(fn (): array => [
            'name' => 'appointment_reminder',
            'category' => MessageTemplateCategory::WhatsAppTemplate,
            'body' => 'Hello {{1}}, this is a reminder for your upcoming appointment.',
        ]);
    }
}
