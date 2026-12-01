<?php

namespace App\Domains\WhatsApp\Models;

use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Models\Business;
use Database\Factories\WhatsAppAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'business_id',
    'label',
    'waba_id',
    'phone_number_id',
    'display_phone_number',
    'verified_name',
    'access_token',
    'status',
    'last_verified_at',
    'metadata',
])]
#[Hidden(['access_token'])]
class WhatsAppAccount extends Model
{
    /** @use HasFactory<WhatsAppAccountFactory> */
    use HasFactory;

    protected $table = 'whatsapp_accounts';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): WhatsAppAccountFactory
    {
        return WhatsAppAccountFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'status' => WhatsAppAccountStatus::class,
            'last_verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Business workspace that owns this WhatsApp connection.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Webhook events received for this WhatsApp account.
     */
    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WhatsAppWebhookEvent::class, 'whatsapp_account_id');
    }
}
