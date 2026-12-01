<?php

namespace App\Models;

use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Domains\KnowledgeHub\Models\KnowledgeAlert;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'industry', 'timezone', 'settings'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    /**
     * Users belonging to this business workspace.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Connected WhatsApp Business accounts for this workspace.
     */
    public function whatsappAccounts(): HasMany
    {
        return $this->hasMany(WhatsAppAccount::class);
    }

    /**
     * AI agents installed in this business workspace.
     */
    public function installedAgents(): HasMany
    {
        return $this->hasMany(InstalledAgent::class);
    }

    /**
     * Knowledge Hub sources belonging to this business workspace.
     */
    public function knowledgeSources(): HasMany
    {
        return $this->hasMany(KnowledgeSource::class);
    }

    /**
     * Knowledge Hub alerts for this business workspace.
     */
    public function knowledgeAlerts(): HasMany
    {
        return $this->hasMany(KnowledgeAlert::class);
    }

    /**
     * Connected third-party or built-in integrations for this workspace.
     */
    public function businessIntegrations(): HasMany
    {
        return $this->hasMany(BusinessIntegration::class);
    }

    /**
     * Clinic appointments coordinated by this workspace.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * WhatsApp contacts interacting with this workspace.
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * Team Inbox conversations belonging to this workspace.
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * Pending and historical staff action approvals for this workspace.
     */
    public function actionApprovals(): HasMany
    {
        return $this->hasMany(ActionApproval::class);
    }

    /**
     * Reusable WhatsApp message templates and quick replies for this workspace.
     */
    public function messageTemplates(): HasMany
    {
        return $this->hasMany(MessageTemplate::class);
    }

    /**
     * Whether this workspace may build a custom agent's knowledge from a website.
     *
     * The single place to check a paid plan when website import becomes a paid feature.
     */
    public function canImportWebsitesForCustomAgents(): bool
    {
        return (bool) config('features.custom_agent_website_import');
    }
}
