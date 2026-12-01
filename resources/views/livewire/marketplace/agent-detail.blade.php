<div class="space-y-6">
    <div>
        <a href="{{ route('marketplace.index') }}" wire:navigate class="text-xs font-medium text-slate-600 hover:text-slate-900">
            &larr; Back to Marketplace
        </a>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center">
        <div>
            <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">
                {{ $template->industry }}
            </span>
            <h1 class="mt-2 text-2xl font-semibold text-slate-900">{{ $template->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $template->purpose }}</p>
        </div>

        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if ($isInstalled)
                    <button
                        type="button"
                        wire:click="uninstallAgent"
                        wire:confirm="Uninstall this agent from your workspace?"
                        class="inline-flex items-center justify-center rounded-lg border border-rose-200 px-4 py-2.5 text-sm font-medium text-rose-700 hover:bg-rose-50"
                    >
                        Uninstall
                    </button>
                @endif

                <button
                    type="button"
                    wire:click="installAgent"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="installAgent">Install Agent</span>
                    <span wire:loading wire:target="installAgent">Installing...</span>
                </button>
            </div>
        @else
            <span class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                Owner or Admin role required to install
            </span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Supported Tasks</h2>
            <ul class="mt-3 space-y-2 text-sm text-slate-700">
                @foreach ($template->supported_tasks ?? [] as $task)
                    <li class="flex items-start gap-2.5">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-emerald-600"></span>
                        <span>{{ $task }}</span>
                    </li>
                @endforeach
            </ul>

            <h3 class="mt-6 text-sm font-semibold text-slate-900">Required Business Information</h3>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($template->required_knowledge ?? [] as $type)
                    @php
                        $label = \App\Domains\KnowledgeHub\Enums\KnowledgeSourceType::tryFrom($type)?->label() ?? ucfirst($type);
                    @endphp
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800">
                        {{ $label }}
                    </span>
                @endforeach
            </div>

            <h3 class="mt-6 text-sm font-semibold text-slate-900">Safety &amp; Limitations</h3>
            <ul class="mt-2 space-y-1.5 text-xs text-slate-600">
                @foreach ($template->limitations ?? [] as $limitation)
                    <li class="flex items-start gap-2">
                        <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-amber-500"></span>
                        <span>{{ $limitation }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="space-y-6">
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Integrations</h2>
                <div class="mt-3 space-y-3">
                    @foreach ($template->integrations_spec ?? [] as $integration)
                        @php
                            $req = $integration['requirement'] ?? 'optional';
                            $badge = match ($req) {
                                'required' => 'bg-rose-100 text-rose-800',
                                'optional' => 'bg-emerald-100 text-emerald-800',
                                default => 'bg-slate-100 text-slate-600',
                            };
                        @endphp
                        <div class="rounded-lg border border-slate-100 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-slate-900">{{ $integration['name'] ?? '' }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-medium uppercase {{ $badge }}">{{ $req }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-600">{{ $integration['description'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Example Conversations</h2>
                <div class="mt-3 space-y-4">
                    @foreach ($template->example_conversations ?? [] as $example)
                        <div class="rounded-lg bg-slate-50 p-4">
                            <p class="text-xs font-semibold text-slate-700">{{ $example['title'] ?? 'Sample Chat' }}</p>
                            <div class="mt-3 space-y-2">
                                @foreach ($example['turns'] ?? [] as $turn)
                                    @php
                                        $isAgent = ($turn['role'] ?? '') === 'agent';
                                    @endphp
                                    <div class="flex {{ $isAgent ? 'justify-end' : 'justify-start' }}">
                                        <div class="max-w-[85%] rounded-lg px-3 py-2 text-xs {{ $isAgent ? 'bg-emerald-600 text-white' : 'bg-white text-slate-800 border border-slate-200' }}">
                                            {{ $turn['text'] ?? '' }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </div>
</div>
