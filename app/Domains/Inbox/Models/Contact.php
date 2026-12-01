<?php

namespace App\Domains\Inbox\Models;

use App\Domains\Inbox\Enums\LeadTemperature;
use App\Models\Business;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'business_id',
    'wa_id',
    'phone',
    'name',
    'opt_in_status',
    'opted_out_at',
    'last_inbound_at',
    'metadata',
])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    protected $table = 'contacts';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): ContactFactory
    {
        return ContactFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opted_out_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Determine whether this contact is within the 24-hour WhatsApp customer service window.
     */
    public function isWithinMessagingWindow(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subHours(24));
    }

    /**
     * Determine whether this contact has opted out of WhatsApp messages.
     */
    public function isOptedOut(): bool
    {
        return $this->opt_in_status === 'opted_out' || $this->opted_out_at !== null;
    }

    /**
     * Real estate lead score saved by the AI agent, or null when this contact was never qualified.
     */
    public function leadTemperature(): ?LeadTemperature
    {
        return LeadTemperature::tryFrom((string) data_get($this->metadata, 'lead.temperature', ''));
    }

    /**
     * Real estate lead details saved by the AI agent (intent, area, budget, ...).
     *
     * @return array<string, string>
     */
    public function leadDetails(): array
    {
        $details = data_get($this->metadata, 'lead.details', []);

        return is_array($details) ? $details : [];
    }

    /**
     * Business workspace that owns this contact.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Conversations belonging to this contact.
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'contact_id');
    }
}
