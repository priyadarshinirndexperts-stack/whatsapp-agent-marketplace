<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Outcomes Analytics</h1>
            <p class="mt-1 text-sm text-slate-600">
                Track AI conversation handling, escalations, and {{ strtolower($profile['outcome_metric_label']) }} conversions.
            </p>
        </div>

        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-xs font-medium shadow-sm">
            @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $window => $label)
                <button
                    type="button"
                    wire:click="$set('days', {{ $window }})"
                    class="rounded-md px-3 py-1.5 transition {{ $days === $window ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Conversations</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $summary['conversations_total'] }}</p>
            <p class="mt-1 text-xs text-slate-600">{{ $summary['conversations_resolved'] }} resolved</p>
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-emerald-800">AI Containment Rate</p>
            <p class="mt-2 text-3xl font-semibold text-emerald-900">{{ $summary['ai_containment_rate'] }}%</p>
            <p class="mt-1 text-xs text-emerald-700">{{ $summary['conversations_ai'] }} handled by AI &middot; {{ $summary['conversations_human'] }} human handover</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $profile['outcome_metric_label'] }}</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $summary['appointments_total'] }}</p>
            <p class="mt-1 text-xs text-slate-600">
                {{ $summary['appointments_whatsapp'] }} booked via WhatsApp &middot; {{ $summary['appointments_confirmed'] }} confirmed &middot; {{ $summary['appointments_pending'] }} pending
            </p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Agent Task Runs</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $summary['task_runs_total'] }}</p>
            <p class="mt-1 text-xs text-slate-600">
                {{ $summary['task_runs_completed'] }} completed &middot; {{ $summary['task_runs_escalated'] }} escalated
            </p>
        </div>
    </div>

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Agent Performance Breakdown</h2>
        <p class="mt-0.5 text-xs text-slate-500">Task runs and verified bookings coordinated per installed assistant in the selected window.</p>

        @if ($agents->isEmpty())
            <p class="mt-4 text-sm text-slate-500">No installed assistants in this workspace yet.</p>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Assistant</th>
                            <th class="pb-3 pr-4">Status</th>
                            <th class="pb-3 pr-4">Task Runs</th>
                            <th class="pb-3 pr-4">Completed</th>
                            <th class="pb-3 pr-4">Escalated</th>
                            <th class="pb-3 text-right">Bookings</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($agents as $agent)
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">{{ $agent->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $agent->template?->industry }}</div>
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                        {{ $agent->status->label() }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-slate-700">{{ $agent->recent_runs_count }}</td>
                                <td class="py-3 pr-4 text-emerald-700 font-medium">{{ $agent->completed_runs_count }}</td>
                                <td class="py-3 pr-4 text-amber-700">{{ $agent->escalated_runs_count }}</td>
                                <td class="py-3 text-right font-semibold text-slate-900">{{ $agent->recent_appointments_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
