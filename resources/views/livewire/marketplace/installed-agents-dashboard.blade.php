<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">My Agents</h1>
            <p class="mt-1 text-sm text-slate-600">Activate, pause, and configure your workspace's AI team members.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($canManage)
                <a href="{{ route('agents.custom') }}" wire:navigate
                    class="inline-flex w-fit items-center rounded-lg border border-emerald-600 px-4 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-50">
                    + Create custom agent
                </a>
            @endif
            <a href="{{ route('marketplace.index') }}" wire:navigate
                class="inline-flex w-fit items-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-emerald-700">
                Browse Marketplace
            </a>
        </div>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errorMessage)
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            {{ $errorMessage }}
        </div>
    @endif

    @if ($agents->isEmpty())
        <section class="rounded-xl border border-slate-200 bg-white p-8 text-center shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">No agents installed yet</h2>
            <p class="mt-1 text-sm text-slate-600">Pick a ready-made agent from the Marketplace, or create your own.</p>
            <a href="{{ route('marketplace.index') }}" wire:navigate
                class="mt-4 inline-flex rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                Explore Agent Catalogue
            </a>
        </section>
    @else
        <div class="space-y-4">
            @foreach ($agents as $agent)
                @php
                    $statusBadge = match ($agent->status) {
                        \App\Domains\Marketplace\Enums\InstalledAgentStatus::Active => 'bg-emerald-100 text-emerald-800',
                        \App\Domains\Marketplace\Enums\InstalledAgentStatus::Testing => 'bg-sky-100 text-sky-800',
                        \App\Domains\Marketplace\Enums\InstalledAgentStatus::Paused => 'bg-slate-200 text-slate-800',
                        default => 'bg-amber-100 text-amber-800',
                    };
                @endphp
                <div
                    class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h2 class="text-lg font-semibold text-slate-900">{{ $agent->name }}</h2>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusBadge }}">
                                {{ $agent->status->label() }}
                            </span>
                            @if ($agent->open_alerts_count > 0)
                                <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">
                                    {{ $agent->open_alerts_count }} knowledge alert(s)
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-600">
                            {{ $agent->isCustom() ? 'Custom agent' : $agent->template?->industry }} &middot;
                            WhatsApp:
                            {{ $agent->whatsappAccount?->display_phone_number ?? $agent->whatsappAccount?->verified_name ?? ($agent->whatsappAccount ? 'Connected Line' : 'Not linked') }}
                            &middot;
                            {{ $agent->knowledge_sources_count }} knowledge source(s)
                        </p>
                    </div>

                    @if ($canManage)
                        <div class="flex flex-wrap items-center gap-2">

                            <a href="{{ route($agent->isCustom() ? 'agents.custom' : 'agents.onboarding', ['installedAgent' => $agent->id]) }}"
                                wire:navigate
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                Configure
                            </a>

                            @if ($agent->status === \App\Domains\Marketplace\Enums\InstalledAgentStatus::Active)
                                <button type="button" wire:click="pause({{ $agent->id }})"
                                    class="rounded-lg border border-amber-300 px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-50">
                                    Pause
                                </button>
                            @else
                                <button type="button" wire:click="activate({{ $agent->id }})"
                                    class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                                    Activate
                                </button>
                            @endif

                            <button type="button" wire:click="uninstall({{ $agent->id }})"
                                class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                Remove
                            </button>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>