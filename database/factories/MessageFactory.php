<?php

namespace Database\Factories;

use App\Domains\Inbox\Enums\MessageDirection;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'wamid' => null,
            'direction' => MessageDirection::Inbound,
            'sender_type' => MessageSenderType::Contact,
            'sender_user_id' => null,
            'type' => 'text',
            'body' => fake()->sentence(),
            'payload' => [],
            'delivery_status' => 'received',
        ];
    }
}
