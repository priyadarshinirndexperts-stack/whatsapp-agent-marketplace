<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">{{ $profile['outcome_metric_label'] }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                Review and confirm WhatsApp AI bookings. Availability is tracked automatically from your connected Google Calendar.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('calendar.index') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg border px-3.5 py-2 text-xs font-medium {{ $hasExternalCalendar ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900 hover:bg-amber-100' }}"
            >
                <span class="h-1.5 w-1.5 rounded-full {{ $hasExternalCalendar ? 'bg-emerald-600' : 'bg-amber-500' }}"></span>
                {{ $hasExternalCalendar ? 'Google Calendar Synced' : 'Connect Google Calendar' }}
            </a>

            <a
                href="{{ route('inbox.index') }}"
                wire:navigate
                class="inline-flex w-fit items-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
            >
                Team Inbox &rarr;
            </a>
        </div>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $counts['all'] }}</p>
            <p class="mt-1 text-xs font-medium text-emerald-700">{{ $counts['whatsapp'] }} booked via WhatsApp</p>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50/50 p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-amber-800">Pending Approval</p>
            <p class="mt-1 text-2xl font-semibold text-amber-900">{{ $counts[\App\Domains\Integrations\Enums\AppointmentStatus::PendingApproval->value] }}</p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-emerald-800">Confirmed</p>
            <p class="mt-1 text-2xl font-semibold text-emerald-900">{{ $counts[\App\Domains\Integrations\Enums\AppointmentStatus::Confirmed->value] }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Cancelled</p>
            <p class="mt-1 text-2xl font-semibold text-slate-700">{{ $counts[\App\Domains\Integrations\Enums\AppointmentStatus::Cancelled->value] }}</p>
        </div>
    </div>

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-4 sm:flex-row sm:items-center">
            <div class="flex flex-wrap gap-2">
                @php
                    $tabs = [
                        'all' => 'All',
                        'whatsapp' => 'Booked via WhatsApp',
                        \App\Domains\Integrations\Enums\AppointmentStatus::PendingApproval->value => 'Pending',
                        \App\Domains\Integrations\Enums\AppointmentStatus::Confirmed->value => 'Confirmed',
                        \App\Domains\Integrations\Enums\AppointmentStatus::Cancelled->value => 'Cancelled',
                    ];
                @endphp
                @foreach ($tabs as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('statusFilter', '{{ $key }}')"
                        class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $statusFilter === $key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                    >
                        {{ $label }} ({{ $counts[$key] ?? 0 }})
                    </button>
                @endforeach
            </div>

            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Search name, phone, service, or ref..."
                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm sm:w-72"
            >
        </div>

        @if ($appointments->isEmpty())
            <div class="py-10 text-center">
                <p class="text-sm font-medium text-slate-700">No bookings match this view yet.</p>
                <p class="mt-1 text-xs text-slate-500">
                    Requests scheduled by your WhatsApp AI agent will appear here automatically.
                </p>
            </div>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Ref</th>
                            <th class="pb-3 pr-4">Customer / Contact</th>
                            <th class="pb-3 pr-4">Service</th>
                            <th class="pb-3 pr-4">Date &amp; Time</th>
                            <th class="pb-3 pr-4">Status</th>
                            <th class="pb-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($appointments as $apt)
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="font-mono text-xs font-semibold text-emerald-700">{{ $apt->reference_code }}</div>
                                    <div class="mt-0.5 flex flex-wrap gap-1">
                                        @if ($apt->isBookedViaWhatsApp())
                                            <span class="inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700">WhatsApp</span>
                                        @endif
                                        @if ($apt->external_event_id)
                                            <span class="inline-block rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-medium text-sky-700">Google Cal</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">{{ $apt->patient_name }}</div>
                                    <div class="text-xs text-slate-500">{{ $apt->patient_phone }}</div>
                                </td>
                                <td class="py-3 pr-4 text-slate-700">{{ $apt->service_name }}</td>
                                <td class="py-3 pr-4 text-slate-700">
                                    {{ $apt->scheduled_date?->format('Y-m-d') }} &middot; {{ $apt->scheduled_time }}
                                    <span class="text-xs text-slate-400">({{ $apt->duration_minutes ?: 30 }} min)</span>
                                </td>
                                <td class="py-3 pr-4">
                                    @php
                                        $badge = match ($apt->status) {
                                            \App\Domains\Integrations\Enums\AppointmentStatus::Confirmed => 'bg-emerald-100 text-emerald-800',
                                            \App\Domains\Integrations\Enums\AppointmentStatus::Cancelled => 'bg-rose-100 text-rose-800',
                                            default => 'bg-amber-100 text-amber-800',
                                        };
                                    @endphp
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge }}">{{ $apt->status->label() }}</span>
                                </td>
                                <td class="py-3 text-right">
                                    @if ($canOperateInbox && $apt->status !== \App\Domains\Integrations\Enums\AppointmentStatus::Cancelled)
                                        <div class="inline-flex gap-2">
                                            @if ($apt->status === \App\Domains\Integrations\Enums\AppointmentStatus::PendingApproval)
                                                <button type="button" wire:click="confirmAppointment({{ $apt->id }})" class="rounded bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                                    Confirm
                                                </button>
                                            @endif
                                            <button type="button" wire:click="cancelAppointment({{ $apt->id }})" class="rounded border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                                Cancel
                                            </button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
