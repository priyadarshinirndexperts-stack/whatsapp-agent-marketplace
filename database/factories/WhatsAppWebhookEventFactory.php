<?php

namespace Database\Factories;

use App\Domains\WhatsApp\Enums\WebhookEventStatus;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppWebhookEvent>
 */
class WhatsAppWebhookEventFactory extends Factory
{
    protected $model = WhatsAppWebhookEvent::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [],
        ];

        return [
            'whatsapp_account_id' => null,
            'event_hash' => hash('sha256', fake()->unique()->uuid()),
            'object_type' => 'whatsapp_business_account',
            'phone_number_id' => null,
            'payload' => $payload,
            'status' => WebhookEventStatus::Pending,
            'processed_at' => null,
            'error_message' => null,
        ];
    }
}
