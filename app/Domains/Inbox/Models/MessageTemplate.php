<?php

namespace App\Domains\Inbox\Models;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Enums\MetaTemplateStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Database\Factories\MessageTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'business_id',
    'whatsapp_account_id',
    'name',
    'category',
    'industry',
    'language',
    'body',
    'is_active',
    'is_prebuilt',
    'meta_category',
    'meta_template_id',
    'meta_status',
    'meta_rejection_reason',
    'meta_submitted_at',
    'meta_status_updated_at',
])]
class MessageTemplate extends Model
{
    /** @use HasFactory<MessageTemplateFactory> */
    use HasFactory;

    protected $table = 'message_templates';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): MessageTemplateFactory
    {
        return MessageTemplateFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => MessageTemplateCategory::class,
            'is_active' => 'boolean',
            'is_prebuilt' => 'boolean',
            'meta_status' => MetaTemplateStatus::class,
            'meta_submitted_at' => 'datetime',
            'meta_status_updated_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this message template.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * WhatsApp account (and its WABA) the template was submitted to for Meta approval.
     */
    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class);
    }

    /**
     * Whether this template has to be approved by Meta before it can be sent.
     */
    public function requiresMetaApproval(): bool
    {
        return $this->category === MessageTemplateCategory::WhatsAppTemplate;
    }
}
