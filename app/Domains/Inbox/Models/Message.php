<?php

namespace App\Domains\Inbox\Models;

use App\Domains\Inbox\Enums\MessageDirection;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Models\User;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conversation_id',
    'wamid',
    'direction',
    'sender_type',
    'sender_user_id',
    'type',
    'body',
    'payload',
    'delivery_status',
])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $table = 'messages';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): MessageFactory
    {
        return MessageFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'sender_type' => MessageSenderType::class,
            'payload' => 'array',
        ];
    }

    /**
     * Conversation containing this message.
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * Staff user who sent this message when sender_type is Human.
     */
    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
