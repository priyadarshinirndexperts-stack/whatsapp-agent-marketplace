<?php

namespace App\Domains\Marketplace\Models;

use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\McpConnection;
use App\Domains\KnowledgeHub\Models\KnowledgeAlert;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Database\Factories\InstalledAgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'business_id',
    'agent_template_id',
    'whatsapp_account_id',
    'name',
    'status',
    'config',
    'onboarding_completed_at',
    'activated_at',
])]
class InstalledAgent extends Model
{
    /** @use HasFactory<InstalledAgentFactory> */
    use HasFactory;

    protected $table = 'installed_agents';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): InstalledAgentFactory
    {
        return InstalledAgentFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InstalledAgentStatus::class,
            'config' => 'array',
            'onboarding_completed_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    /**
     * Business workspace that owns this installed agent.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Another agent already active on this agent's WhatsApp number, if any. Only one agent may answer a number.
     */
    public function otherActiveAgentOnSameNumber(): ?self
    {
        if ($this->whatsapp_account_id === null) {
            return null;
        }

        return self::query()
            ->where('whatsapp_account_id', $this->whatsapp_account_id)
            ->whereKeyNot($this->getKey())
            ->where('status', InstalledAgentStatus::Active->value)
            ->first();
    }

    /**
     * Whether the client built this agent themselves rather than installing a marketplace template.
     */
    public function isCustom(): bool
    {
        return $this->agent_template_id === null;
    }

    /**
     * Website tool (MCP) server whose allowed tools this agent may use, for custom and marketplace agents alike.
     */
    public function mcpConnection(): HasOne
    {
        return $this->hasOne(McpConnection::class, 'installed_agent_id');
    }

    /**
     * Marketplace template this agent was installed from.
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AgentTemplate::class, 'agent_template_id');
    }

    /**
     * WhatsApp line assigned to this agent.
     */
    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    /**
     * Approved Knowledge Hub sources linked to this agent.
     */
    public function knowledgeSources(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeSource::class, 'agent_knowledge_links')
            ->withTimestamps();
    }

    /**
     * Knowledge alerts associated with this installed agent.
     */
    public function knowledgeAlerts(): HasMany
    {
        return $this->hasMany(KnowledgeAlert::class, 'installed_agent_id');
    }

    /**
     * Task execution runs initiated by this installed agent.
     */
    public function taskRuns(): HasMany
    {
        return $this->hasMany(AgentTaskRun::class, 'installed_agent_id');
    }

    /**
     * Bookings or appointments coordinated by this installed agent.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'installed_agent_id');
    }
}
