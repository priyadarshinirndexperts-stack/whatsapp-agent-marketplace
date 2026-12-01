{{--
    Lets the business connect its website's MCP server and grant the agent each tool.
    Needs: $connection (?McpConnection with tools), $toolKinds, $hasCalendar, and the ManagesWebsiteTools trait on the component.
--}}
<div class="space-y-4">
    <form wire:submit="connectMcp" class="grid gap-3 sm:grid-cols-2">
        <div>
            <label for="mcpUrl" class="block text-xs font-medium text-slate-700">MCP server address</label>
            <input id="mcpUrl" type="url" wire:model="mcpUrl" placeholder="https://yourwebsite.com/mcp" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @error('mcpUrl') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="mcpToken" class="block text-xs font-medium text-slate-700">Access key</label>
            <input id="mcpToken" type="password" autocomplete="off" wire:model="mcpToken" placeholder="{{ $connection?->access_token ? 'Saved. Leave blank to keep it' : 'If your server needs one' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @error('mcpToken') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-wrap gap-2 sm:col-span-2">
            <button type="submit" wire:loading.attr="disabled" wire:target="connectMcp" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">
                {{ $connection ? 'Reconnect' : 'Connect' }}
            </button>
            @if ($connection)
                <button type="button" wire:click="refreshTools" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Refresh tools</button>
                <button type="button" wire:click="disconnectMcp" wire:confirm="Disconnect your website tools?" class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">Disconnect</button>
            @endif
        </div>
    </form>

    @if ($connection?->last_error)
        <p class="text-xs text-rose-700">{{ $connection->last_error }}</p>
    @endif

    @if ($connection && $connection->tools->isNotEmpty())
        <form wire:submit="saveTools" class="space-y-3 border-t border-slate-100 pt-4">
            <p class="text-xs text-slate-600">Tick each tool this agent may use. New or changed tools start switched off and must be allowed again. Only mark a tool as "Reads information" if it changes nothing, because it runs without asking the customer.</p>

            @foreach ($connection->tools as $tool)
                <div wire:key="tool-{{ $tool->id }}" class="space-y-2 rounded-lg border border-slate-200 p-3">
                    <label class="flex items-start gap-3">
                        <input type="checkbox" wire:model="toolSettings.{{ $tool->id }}.enabled" class="mt-1 rounded border-slate-300 text-emerald-600">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">{{ $tool->name }}</span>
                            <span class="block text-xs text-slate-600">{{ $tool->description ?: 'No description provided.' }}</span>
                            @if ($tool->argumentNames() !== [])
                                <span class="block text-[11px] text-slate-400">Inputs: {{ implode(', ', $tool->argumentNames()) }}</span>
                            @endif
                        </span>
                    </label>

                    <select wire:model.live="toolSettings.{{ $tool->id }}.kind" aria-label="How {{ $tool->name }} is treated" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs sm:w-96">
                        @foreach ($toolKinds as $kind)
                            <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                        @endforeach
                    </select>

                    @if (($toolSettings[$tool->id]['kind'] ?? '') === 'change' && preg_match('/^(list|get|search|find|lookup|look_up|check|view|show|read|fetch)[_\-]/i', $tool->name) === 1)
                    <p class="text-[11px] text-amber-700">
                        This tool's name suggests it only looks things up. If it changes nothing, choose "Reads information" so customers aren't asked to confirm every search.
                    </p>
                @endif

                @if (($toolSettings[$tool->id]['kind'] ?? '') === 'booking')
                        <div class="grid gap-2 sm:grid-cols-3">
                            @foreach (['date_argument' => 'Date input', 'time_argument' => 'Time input (if separate)'] as $field => $fieldLabel)
                                <label class="text-[11px] font-medium text-slate-600">{{ $fieldLabel }}
                                    <select wire:model="toolSettings.{{ $tool->id }}.{{ $field }}" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                        <option value="">Not set</option>
                                        @foreach ($tool->argumentNames() as $argument)
                                            <option value="{{ $argument }}">{{ $argument }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                            <label class="text-[11px] font-medium text-slate-600">Length in minutes
                                <input type="number" wire:model="toolSettings.{{ $tool->id }}.duration_minutes" class="mt-1 block w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                            </label>
                        </div>
                    @endif
                </div>
            @endforeach

            <label class="flex items-start gap-2 text-xs text-slate-700">
                <input type="checkbox" wire:model="writeBookingsToCalendar" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                <span>Also add confirmed bookings to my Google Calendar. Leave off if your website already adds them.</span>
            </label>
            <p class="text-[11px] text-slate-500">
                {{ $hasCalendar ? 'Your calendar is connected: busy times are never booked.' : 'No calendar connected. Connect one under Calendar & Integrations to use it as a backup check.' }}
            </p>

            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Save tool permissions</button>
        </form>
    @endif
</div>
