<?php

namespace App\Domains\Marketplace\Models;

use Database\Factories\AgentTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'slug',
    'name',
    'industry',
    'tagline',
    'purpose',
    'supported_tasks',
    'required_knowledge',
    'integrations_spec',
    'limitations',
    'example_conversations',
    'default_config',
    'is_featured',
    'is_active',
])]
class AgentTemplate extends Model
{
    /** @use HasFactory<AgentTemplateFactory> */
    use HasFactory;

    protected $table = 'agent_templates';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): AgentTemplateFactory
    {
        return AgentTemplateFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'supported_tasks' => 'array',
            'required_knowledge' => 'array',
            'integrations_spec' => 'array',
            'limitations' => 'array',
            'example_conversations' => 'array',
            'default_config' => 'array',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Industries that have at least one installable agent, in a stable order for sign-up and filters.
     *
     * @return array<int, string>
     */
    public static function activeIndustries(): array
    {
        return static::query()
            ->where('is_active', true)
            ->distinct()
            ->orderBy('industry')
            ->pluck('industry')
            ->all();
    }

    /**
     * Installations of this agent template across workspaces.
     */
    public function installedAgents(): HasMany
    {
        return $this->hasMany(InstalledAgent::class, 'agent_template_id');
    }
}
