<div class="space-y-8">
    @if ($user?->isSuperAdmin() && ! $business)
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-6 text-white shadow-sm">
            <h1 class="text-xl font-semibold">Platform Super Admin Account</h1>
            <p class="mt-1 text-sm text-slate-300">
                Manage all client workspaces, WhatsApp connections, webhook logs, and agents in the Platform Admin Portal.
            </p>
            <a
                href="{{ route('admin.overview') }}"
                wire:navigate
                class="mt-4 inline-flex rounded-lg bg-emerald-500 px-4 py-2 text-sm font-medium text-slate-950 hover:bg-emerald-400"
            >
                Open Platform Admin Portal
            </a>
        </div>
    @else
        <!-- Industry-tailored Header -->
        <div class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-emerald-700">
                        {{ $business?->industry ?? 'Business Workspace' }}
                    </span>
                    @if ($role)
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700">
                            {{ $role->label() }} View
                        </span>
                    @endif
                </div>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $business?->name ?? 'Workspace' }}</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $profile['headline_subtitle'] }}</p>
            </div>

            <div class="flex flex-wrap gap-3">
                @if ($canManageSetup)
                    <a
                        href="{{ route('marketplace.index') }}"
                        wire:navigate
                        class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-emerald-700"
                    >
                        Browse Agent Marketplace
                    </a>
                    <a
                        href="{{ route('whatsapp.accounts') }}"
                        wire:navigate
                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $isWhatsAppConnected ? 'WhatsApp Channel' : 'Connect WhatsApp' }}
                    </a>
                @else
                    <a
                        href="{{ route('appointments.index') }}"
                        wire:navigate
                        class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-emerald-700"
                    >
                        Open {{ $profile['outcome_metric_label'] }}
                    </a>
                @endif
            </div>
        </div>

        <!-- Industry & Role Metrics -->
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $profile['outcome_metric_label'] }}</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $appointmentsCount }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ $whatsappAppointmentsCount }} booked via WhatsApp &middot; {{ $pendingAppointmentsCount }} {{ $profile['pending_metric_label'] }}
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Active AI Assistants</p>
                <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $activeAgentsCount }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ $installedAgentsCount }} installed &middot;
                    {{ $isWhatsAppConnected ? 'WhatsApp live' : 'WhatsApp not connected' }}
                </p>
            </div>

            @if ($canManageSetup)
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $profile['knowledge_card_title'] }}</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $knowledgeCount }}</p>
                    <p class="mt-1 text-xs text-slate-600">
                        {{ $openAlertsCount > 0 ? "{$openAlertsCount} alert(s) to review" : 'All linked facts verified' }}
                    </p>
                </div>
            @else
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">WhatsApp Line</p>
                    <p class="mt-2 text-lg font-semibold {{ $isWhatsAppConnected ? 'text-emerald-700' : 'text-amber-700' }}">
                        {{ $isWhatsAppConnected ? 'Online' : 'Offline' }}
                    </p>
                    <p class="mt-1 text-xs text-slate-600">
                        {{ $primaryAccount?->display_phone_number ?? $primaryAccount?->verified_name ?? 'Managed by workspace owner' }}
                    </p>
                </div>
            @endif
        </div>

        @if (! $canManageSetup)
            <!-- Staff / Operator Daily Queue -->
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ $profile['daily_focus_title'] }}</h2>
                        <ul class="mt-1 space-y-0.5 text-xs text-slate-600">
                            @foreach ($profile['daily_tips'] as $tip)
                                <li>&bull; {{ $tip }}</li>
                            @endforeach
                        </ul>
                    </div>

                    <a href="{{ route('appointments.index') }}" wire:navigate class="text-xs font-medium text-emerald-700 hover:underline">
                        View all &rarr;
                    </a>
                </div>

                @if ($recentAppointments->isEmpty())
                    <p class="mt-4 text-sm text-slate-500">No recent bookings or requests yet.</p>
                @else
                    <div class="mt-4 divide-y divide-slate-100">
                        @foreach ($recentAppointments as $apt)
                            <div class="flex items-center justify-between py-3 text-sm">
                                <div>
                                    <span class="font-medium text-slate-900">{{ $apt->patient_name }}</span>
                                    <span class="text-slate-500"> &middot; {{ $apt->service_name }}</span>
                                    <p class="text-xs text-slate-500">{{ $apt->scheduled_date?->format('Y-m-d') }} at {{ $apt->scheduled_time }}</p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">
                                    {{ $apt->status->label() }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @else
            <!-- Owner / Admin Industry-Matched Marketplace Agents -->
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ $profile['recommended_heading'] }}</h2>
                        <p class="mt-0.5 text-xs text-slate-600">{{ $profile['recommended_subtitle'] }}</p>
                    </div>
                    <a href="{{ route('marketplace.index') }}" wire:navigate class="text-xs font-medium text-emerald-700 hover:underline">
                        View all agents &rarr;
                    </a>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-3">
                    @foreach ($recommendedTemplates as $template)
                        <a
                            href="{{ route('marketplace.show', ['slug' => $template->slug]) }}"
                            wire:navigate
                            class="block rounded-lg border border-slate-200 p-4 transition hover:border-emerald-600"
                        >
                            <span class="text-[11px] font-medium text-emerald-700">{{ $template->industry }}</span>
                            <h3 class="mt-1 text-sm font-semibold text-slate-900">{{ $template->name }}</h3>
                            <p class="mt-1 text-xs text-slate-600">{{ $template->tagline }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</div>
