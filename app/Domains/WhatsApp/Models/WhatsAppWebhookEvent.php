<?php

namespace App\Domains\WhatsApp\Models;

use App\Domains\WhatsApp\Enums\WebhookEventStatus;
use Database\Factories\WhatsAppWebhookEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'whatsapp_account_id',
    'event_hash',
    'object_type',
    'phone_number_id',
    'payload',
    'status',
    'processed_at',
    'error_message',
])]
class WhatsAppWebhookEvent extends Model
{
    /** @use HasFactory<WhatsAppWebhookEventFactory> */
    use HasFactory;

    use MassPrunable;

    protected $table = 'whatsapp_webhook_events';

    /**
     * Raw Meta payloads hold customer messages and phone numbers, so they are deleted after the retention period.
     *
     * The conversation and messages saved in the Team Inbox are kept; only the raw webhook copy is removed.
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays((int) config('whatsapp.webhook_retention_days', 30)));
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): WhatsAppWebhookEventFactory
    {
        return WhatsAppWebhookEventFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => WebhookEventStatus::class,
            'processed_at' => 'datetime',
        ];
    }

    /**
     * WhatsApp account matched to this webhook event.
     */
    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }
}
