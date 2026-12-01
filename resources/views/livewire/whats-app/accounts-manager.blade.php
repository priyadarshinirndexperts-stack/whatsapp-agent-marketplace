<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">WhatsApp Channel</h1>
        <p class="mt-1 text-sm text-slate-600">
            Connect your business WhatsApp number so your installed AI agents can respond to customers.
        </p>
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

    @if ($accounts->isEmpty())
        <section class="rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
            <div class="max-w-xl">
                <h2 class="text-lg font-semibold text-slate-900">Connect your WhatsApp Business account</h2>
                <p class="mt-2 text-sm text-slate-600">
                    Link your official WhatsApp number through Meta's guided setup. You will not need to copy API keys,
                    configure webhooks, or build bot flows.
                </p>

                @if ($canManage)
                    <div class="mt-6">
                        @include('livewire.whats-app.partials.connect-button', [
                            'embeddedAction' => 'completeEmbeddedSignup',
                            'fallbackAction' => 'connectWithMeta',
                            'buttonClass' => 'inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50',
                        ])
                    </div>
                @else
                    <p class="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-800">
                        Ask your workspace Owner or Admin to connect the business WhatsApp number.
                    </p>
                @endif
            </div>
        </section>
    @else
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Connected Business Line</h2>

            <div class="mt-4 divide-y divide-slate-100">
                @foreach ($accounts as $account)
                    <div class="flex flex-col justify-between gap-4 py-4 sm:flex-row sm:items-center">
                        <div>
                            <div class="flex items-center gap-2.5">
                                <span class="text-base font-semibold text-slate-900">
                                    {{ $account->display_phone_number ?? 'WhatsApp Business Line' }}
                                </span>
                                @php
                                    $badgeClass = match ($account->status) {
                                        \App\Domains\WhatsApp\Enums\WhatsAppAccountStatus::Connected => 'bg-emerald-100 text-emerald-800',
                                        \App\Domains\WhatsApp\Enums\WhatsAppAccountStatus::Error => 'bg-rose-100 text-rose-800',
                                        default => 'bg-amber-100 text-amber-800',
                                    };
                                @endphp
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badgeClass }}">
                                    {{ $account->status->label() }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-slate-600">
                                {{ $account->verified_name ?? $business?->name }}
                            </p>
                            @if ($account->last_verified_at)
                                <p class="mt-1 text-xs text-slate-500">
                                    Verified {{ $account->last_verified_at->diffForHumans() }}
                                </p>
                            @endif

                            @if ($account->status === \App\Domains\WhatsApp\Enums\WhatsAppAccountStatus::Error)
                                <p class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs text-rose-800">
                                    Meta token expired or rejected ({{ data_get($account->metadata, 'last_error', 'Authentication failed') }}). Reconnect below to resume replies.
                                </p>
                            @endif
                        </div>

                        @if ($canManage)
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($account->status === \App\Domains\WhatsApp\Enums\WhatsAppAccountStatus::Error)
                                    @include('livewire.whats-app.partials.connect-button', [
                                        'embeddedAction' => 'completeEmbeddedSignup',
                                        'fallbackAction' => 'connectWithMeta',
                                        'buttonClass' => 'inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50',
                                    ])
                                @endif

                                <button type="button" wire:click="disconnectAccount({{ $account->id }})"
                                    class="inline-flex w-fit items-center rounded-lg border border-rose-200 px-3.5 py-2 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                    Disconnect
                                </button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>