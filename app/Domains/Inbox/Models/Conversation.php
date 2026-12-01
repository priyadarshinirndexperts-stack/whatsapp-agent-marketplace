<?php

namespace App\Domains\Inbox\Models;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use App\Models\User;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'business_id',
    'whatsapp_account_id',
    'installed_agent_id',
    'contact_id',
    'handling_mode',
    'assigned_user_id',
    'status',
    'tags',
    'last_message_at',
    'last_message_preview',
])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    protected $table = 'conversations';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'handling_mode' => ConversationHandlingMode::class,
            'status' => ConversationStatus::class,
            'tags' => 'array',
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this conversation.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * WhatsApp account used for this conversation.
     */
    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    /**
     * Installed agent assigned to this conversation.
     */
    public function installedAgent(): BelongsTo
    {
        return $this->belongsTo(InstalledAgent::class, 'installed_agent_id');
    }

    /**
     * Customer contact in this conversation.
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * Staff user currently assigned to this conversation.
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * Messages exchanged in this conversation.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id')->orderBy('id');
    }

    /**
     * Internal staff notes attached to this conversation.
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ConversationNote::class, 'conversation_id')->latest('id');
    }

    /**
     * Handover and escalation history events.
     */
    public function escalations(): HasMany
    {
        return $this->hasMany(EscalationEvent::class, 'conversation_id')->latest('id');
    }

    /**
     * Sensitive action approvals linked to this conversation.
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(ActionApproval::class, 'conversation_id')->latest('id');
    }

    /**
     * Resolve the connected WhatsApp account for this thread, re-linking to the business line if detached.
     */
    public function resolveWhatsAppAccount(): ?WhatsAppAccount
    {
        $this->loadMissing(['whatsappAccount', 'installedAgent.whatsappAccount', 'business']);

        if ($this->whatsappAccount instanceof WhatsAppAccount && $this->whatsappAccount->status === WhatsAppAccountStatus::Connected) {
            return $this->whatsappAccount;
        }

        $agentLine = $this->installedAgent?->whatsappAccount;

        if ($agentLine instanceof WhatsAppAccount && $agentLine->status === WhatsAppAccountStatus::Connected) {
            $this->update(['whatsapp_account_id' => $agentLine->getKey()]);

            return $agentLine;
        }

        $businessLine = $this->business?->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected->value)
            ->latest('id')
            ->first();

        if ($businessLine instanceof WhatsAppAccount) {
            $this->update(['whatsapp_account_id' => $businessLine->getKey()]);

            return $businessLine;
        }

        return $this->whatsappAccount;
    }
}
