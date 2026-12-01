<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Agent Marketplace</h1>
            <p class="mt-1 text-sm text-slate-600">
                Choose a ready-to-use, industry-specific AI agent and configure it with your business details.
            </p>
        </div>

        <a href="{{ route('agents.custom') }}" wire:navigate
            class="inline-flex w-fit items-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 sm:ml-auto">
            + Create custom agent
        </a>

        <a href="{{ route('agents.index') }}" wire:navigate
            class="inline-flex w-fit items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            My Agents
        </a>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div
        class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center">
        <div class="flex-1">
            <input type="search" wire:model.live.debounce.250ms="search"
                placeholder="Search agents by role, industry, or task..."
                class="block w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-1 focus:ring-emerald-600">
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="$set('industry', 'All')"
                class="rounded-full px-3.5 py-1.5 text-xs font-medium {{ $industry === 'All' ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                All Industries
            </button>
            @foreach ($industries as $industryName)
                <button type="button" wire:click="$set('industry', '{{ addslashes($industryName) }}')"
                    class="rounded-full px-3.5 py-1.5 text-xs font-medium {{ $industry === $industryName ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    {{ $industryName }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($templates->isEmpty())
        <div class="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
            No agents matched your filter. Try clearing the search or switching industries.
        </div>
    @else
        <div class="grid gap-5 md:grid-cols-2">
            @foreach ($templates as $template)
                <article class="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">
                                {{ $template->industry }}
                            </span>
                            @if (in_array($template->id, $installedTemplateIds, true))
                                <span
                                    class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                    Installed
                                </span>
                            @endif
                        </div>

                        <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $template->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $template->tagline }}</p>

                        <ul class="mt-4 space-y-1.5 text-xs text-slate-600">
                            @foreach (array_slice($template->supported_tasks ?? [], 0, 3) as $task)
                                <li class="flex items-start gap-2">
                                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-600"></span>
                                    <span>{{ $task }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="mt-6 flex items-center justify-between gap-2 border-t border-slate-100 pt-4">
                        <span class="text-xs text-slate-500">
                            Needs {{ count($template->required_knowledge ?? []) }} knowledge area(s)
                        </span>

                        <div class="flex items-center gap-2">
                            @if ($canManage && in_array($template->id, $installedTemplateIds, true))
                                <button type="button" wire:click="uninstall({{ $template->id }})"
                                    wire:confirm="Uninstall this agent from your workspace?"
                                    class="inline-flex items-center rounded-lg border border-rose-200 px-3 py-2 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                    Uninstall
                                </button>
                            @endif

                            <a href="{{ route('marketplace.show', ['slug' => $template->slug]) }}" wire:navigate
                                class="inline-flex items-center rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-medium text-white hover:bg-slate-800">
                                View &amp; Install
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>