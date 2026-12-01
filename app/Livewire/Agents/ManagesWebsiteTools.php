<?php

namespace App\Livewire\Agents;

use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Exceptions\McpException;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\Integrations\Models\McpConnection;
use App\Domains\Integrations\Services\McpClient;
use App\Domains\Integrations\Services\McpToolSync;
use App\Domains\Marketplace\Models\InstalledAgent;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * The setup step where a business connects its website's MCP server and decides which tools an agent may use.
 *
 * Shared by the custom agent builder and the marketplace agent setup wizard. Every tool starts switched off; the
 * business grants each one and says whether it only reads, changes data, or makes a booking.
 */
trait ManagesWebsiteTools
{
    public string $mcpUrl = '';

    public string $mcpToken = '';

    public bool $writeBookingsToCalendar = false;

    /** @var array<int, array{enabled: bool, kind: string, date_argument: string, time_argument: string, duration_minutes: int|string}> */
    public array $toolSettings = [];

    /**
     * The agent whose website tools are being set up, after checking the user may manage it.
     */
    abstract protected function websiteToolsAgent(): InstalledAgent;

    /**
     * Connect the website's MCP server and read the tools it offers.
     */
    public function connectMcp(McpToolSync $sync, McpClient $client): void
    {
        $this->resetFeedback();
        $agent = $this->websiteToolsAgent();

        $this->validate([
            'mcpUrl' => ['required', 'url', 'max:2048'],
            'mcpToken' => ['nullable', 'string', 'max:4000'],
        ]);

        try {
            $client->validateServerUrl($this->mcpUrl);
        } catch (InvalidArgumentException) {
            $this->addError('mcpUrl', 'Enter a public MCP server address that starts with https://.');

            return;
        }

        $existing = $agent->mcpConnection;

        // A different server is a different set of tools, and must not receive the old server's key.
        if ($existing !== null && $existing->url !== trim($this->mcpUrl)) {
            $existing->delete();
            $existing = null;
        }

        McpConnection::query()->updateOrCreate(
            ['installed_agent_id' => $agent->getKey()],
            [
                'url' => trim($this->mcpUrl),
                'access_token' => trim($this->mcpToken) !== '' ? trim($this->mcpToken) : $existing?->access_token,
                'status' => IntegrationStatus::Disconnected,
            ],
        );

        $this->mcpToken = '';
        $this->refreshTools($sync);
    }

    public function refreshTools(McpToolSync $sync): void
    {
        $this->resetFeedback();
        $connection = $this->websiteToolsAgent()->mcpConnection()->first();

        if ($connection === null) {
            return;
        }

        try {
            $count = $sync->sync($connection);
        } catch (McpException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->loadToolSettings($connection->fresh());
        $this->statusMessage = "Connected. Your website offers {$count} tool(s). Switch on the ones the agent may use, then save.";
    }

    /**
     * Save which tools the agent may use and how each one is treated.
     */
    public function saveTools(): void
    {
        $this->resetFeedback();
        $connection = $this->websiteToolsAgent()->mcpConnection()->with('tools')->first();

        if ($connection === null) {
            return;
        }

        $this->validate([
            'toolSettings.*.kind' => ['required', Rule::enum(ToolKind::class)],
            'toolSettings.*.duration_minutes' => ['required', 'integer', 'between:5,1440'],
        ]);

        $needsDate = [];

        foreach ($connection->tools as $tool) {
            $settings = $this->toolSettings[$tool->getKey()] ?? null;

            if ($settings === null) {
                continue;
            }

            $arguments = $tool->argumentNames();
            $dateArgument = in_array($settings['date_argument'], $arguments, true) ? $settings['date_argument'] : null;

            if ($settings['enabled'] && $settings['kind'] === ToolKind::Booking->value && $dateArgument === null) {
                $needsDate[] = $tool->name;
            }

            $tool->update([
                'is_enabled' => (bool) $settings['enabled'],
                'kind' => ToolKind::from($settings['kind']),
                'date_argument' => $dateArgument,
                'time_argument' => in_array($settings['time_argument'], $arguments, true) ? $settings['time_argument'] : null,
                'duration_minutes' => (int) $settings['duration_minutes'],
            ]);
        }

        $connection->update(['write_bookings_to_calendar' => $this->writeBookingsToCalendar]);

        $this->statusMessage = 'Tool permissions saved.';

        if ($needsDate !== []) {
            $this->errorMessage = 'Choose the date input for: '.implode(', ', $needsDate).'. Until then, bookings with a connected calendar go to your team.';
        }
    }

    public function disconnectMcp(): void
    {
        $this->resetFeedback();
        $this->websiteToolsAgent()->mcpConnection()->delete();

        $this->mcpUrl = '';
        $this->mcpToken = '';
        $this->toolSettings = [];
        $this->writeBookingsToCalendar = false;
        $this->statusMessage = 'Website tools disconnected. Your agent can no longer use them.';
    }

    /**
     * Fill the form from the agent's saved connection.
     */
    protected function loadWebsiteTools(InstalledAgent $agent): void
    {
        $connection = $agent->mcpConnection;

        $this->mcpUrl = (string) $connection?->url;
        $this->writeBookingsToCalendar = (bool) $connection?->write_bookings_to_calendar;
        $this->loadToolSettings($connection);
    }

    private function loadToolSettings(?McpConnection $connection): void
    {
        $this->toolSettings = [];

        foreach ($connection?->tools()->get() ?? [] as $tool) {
            /** @var AgentTool $tool */
            $this->toolSettings[$tool->getKey()] = [
                'enabled' => $tool->is_enabled,
                'kind' => $tool->kind->value,
                'date_argument' => (string) $tool->date_argument,
                'time_argument' => (string) $tool->time_argument,
                'duration_minutes' => $tool->duration_minutes,
            ];
        }
    }
}
