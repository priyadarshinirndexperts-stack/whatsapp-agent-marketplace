<?php

namespace Database\Factories;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'whatsapp_account_id' => null,
            'installed_agent_id' => null,
            'contact_id' => Contact::factory(),
            'handling_mode' => ConversationHandlingMode::Ai,
            'assigned_user_id' => null,
            'status' => ConversationStatus::Open,
            'tags' => [],
            'last_message_at' => now(),
            'last_message_preview' => 'Hello, I need help with an appointment.',
        ];
    }
}
