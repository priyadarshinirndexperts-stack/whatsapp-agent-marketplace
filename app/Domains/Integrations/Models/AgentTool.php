<?php

namespace App\Domains\Integrations\Models;

use App\Domains\Integrations\Enums\ToolKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'mcp_connection_id',
    'name',
    'description',
    'input_schema',
    'schema_hash',
    'is_enabled',
    'kind',
    'date_argument',
    'time_argument',
    'duration_minutes',
])]
class AgentTool extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_schema' => 'array',
            'is_enabled' => 'boolean',
            'kind' => ToolKind::class,
            'duration_minutes' => 'integer',
        ];
    }

    /**
     * MCP server that provides this tool.
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(McpConnection::class, 'mcp_connection_id');
    }

    /**
     * Names of the inputs the tool accepts.
     *
     * @return array<int, string>
     */
    public function argumentNames(): array
    {
        $properties = $this->input_schema['properties'] ?? [];

        return is_array($properties) ? array_map('strval', array_keys($properties)) : [];
    }
}
