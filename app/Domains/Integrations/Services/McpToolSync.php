<?php

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Exceptions\McpException;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\Integrations\Models\McpConnection;
use Illuminate\Support\Facades\DB;

class McpToolSync
{
    public function __construct(private McpClient $client) {}

    /**
     * Refresh a connection's tool list. New tools, and tools whose inputs or description changed, are switched off
     * until the client approves them.
     *
     * @return int Number of tools offered.
     *
     * @throws McpException
     */
    public function sync(McpConnection $connection): int
    {
        try {
            $offered = $this->client->listTools($connection);
        } catch (McpException $exception) {
            $connection->update(['status' => IntegrationStatus::Disconnected, 'last_error' => $exception->getMessage()]);

            throw $exception;
        }

        DB::transaction(function () use ($connection, $offered): void {
            $existing = $connection->tools()->get()->keyBy('name');

            foreach ($offered as $tool) {
                $hash = hash('sha256', (string) json_encode([$tool['input_schema'], $tool['description']]));
                $current = $existing->get($tool['name']);

                if ($current instanceof AgentTool && $current->schema_hash === $hash) {
                    continue;
                }

                // The server's own "read only" claim is not trusted: the client decides what runs without confirmation.
                AgentTool::query()->updateOrCreate(
                    ['mcp_connection_id' => $connection->getKey(), 'name' => $tool['name']],
                    [
                        'description' => $tool['description'],
                        'input_schema' => $tool['input_schema'],
                        'schema_hash' => $hash,
                        'is_enabled' => false,
                        'kind' => $current?->kind ?? ToolKind::Change,
                    ],
                );
            }

            $connection->tools()->whereNotIn('name', array_column($offered, 'name'))->delete();

            $connection->update([
                'status' => IntegrationStatus::Connected,
                'last_error' => null,
                'last_synced_at' => now(),
            ]);
        });

        return count($offered);
    }
}
