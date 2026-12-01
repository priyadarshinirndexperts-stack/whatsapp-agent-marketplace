<div class="space-y-8">
    <div
        class="flex flex-col justify-between gap-4 rounded-xl border border-slate-800 bg-slate-900 p-6 text-white shadow-sm sm:flex-row sm:items-center">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-400">Admin Platform</p>
            <h1 class="mt-1 text-2xl font-semibold">Platform Products &amp; Accounts</h1>
            <p class="mt-1 text-sm text-slate-300">
                Overview of client accounts, registered users, installed products/agents, billing readiness, and connected WhatsApp lines. Client bookings, chats, and runtime activity remain private inside each workspace.
            </p>
        </div>

        <div class="w-full sm:w-64">
            <input type="search" wire:model.live.debounce.250ms="search" placeholder="Filter businesses or users..."
                class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-white placeholder-slate-400 focus:border-emerald-500 focus:outline-none">
        </div>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <!-- Platform-wide KPIs -->
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Client Businesses</p>
            <p class="mt-1.5 text-2xl font-semibold text-slate-900">{{ $stats['businesses'] }}</p>
            <p class="text-xs text-slate-500">{{ $stats['users'] }} total user(s)</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">WhatsApp Lines</p>
            <p class="mt-1.5 text-2xl font-semibold text-emerald-700">{{ $stats['whatsapp_connected'] }}</p>
            <p class="text-xs text-slate-500">{{ $stats['whatsapp_total'] }} total connected</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Installed Agents</p>
            <p class="mt-1.5 text-2xl font-semibold text-slate-900">{{ $stats['agents_total'] }}</p>
            <p class="text-xs text-slate-500">{{ $stats['agents_active'] }} active live</p>
        </div>
    </div>

    @if ($tab === 'businesses')
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">All Client Accounts</h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Account registration, product installations, and plan status (ready for future billing/purchases).
                    </p>
                </div>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Business</th>
                            <th class="pb-3 pr-4">Industry</th>
                            <th class="pb-3 pr-4">Owner(s)</th>
                            <th class="pb-3 pr-4">Members</th>
                            <th class="pb-3 pr-4">WhatsApp</th>
                            <th class="pb-3 pr-4">Products Installed</th>
                            <th class="pb-3 pr-4">Plan / Purchases</th>
                            <th class="pb-3">Signed Up</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($businesses as $biz)
                            @php
                                $owners = $biz->users->filter(fn ($u) => $u->pivot?->role === \App\Enums\BusinessRole::Owner->value);
                            @endphp
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">{{ $biz->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $biz->slug }}</div>
                                </td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->industry ?? '—' }}</td>
                                <td class="py-3 pr-4 text-xs text-slate-700">
                                    @forelse ($owners as $bizOwner)
                                        <div>{{ $bizOwner->name }} <span class="text-slate-400">({{ $bizOwner->email }})</span></div>
                                    @empty
                                        <span class="text-slate-400">—</span>
                                    @endforelse
                                </td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->users_count }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->whatsapp_accounts_count }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->installed_agents_count }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700">
                                        Pre-Billing
                                    </span>
                                </td>
                                <td class="py-3 text-xs text-slate-500">{{ $biz->created_at?->format('M j, Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @elseif ($tab === 'whatsapp')
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">All Connected WhatsApp Lines (Platform View)</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Business</th>
                            <th class="pb-3 pr-4">Phone / Verified Name</th>
                            <th class="pb-3 pr-4">WABA ID</th>
                            <th class="pb-3 pr-4">Phone Number ID</th>
                            <th class="pb-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($whatsappAccounts as $wa)
                            <tr>
                                <td class="py-3 pr-4 font-medium text-slate-900">{{ $wa->business?->name ?? '—' }}</td>
                                <td class="py-3 pr-4 text-slate-700">
                                    {{ $wa->display_phone_number ?? $wa->verified_name ?? 'WhatsApp Line' }}
                                </td>
                                <td class="py-3 pr-4 font-mono text-xs text-slate-600">{{ $wa->waba_id }}</td>
                                <td class="py-3 pr-4 font-mono text-xs text-slate-600">{{ $wa->phone_number_id }}</td>
                                <td class="py-3 text-xs font-medium text-slate-800">{{ $wa->status->label() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-center text-sm text-slate-500">No WhatsApp lines connected
                                    yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif ($tab === 'agents')
        <div class="space-y-6">
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Marketplace Catalogue Templates</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Template</th>
                                <th class="pb-3 pr-4">Industry</th>
                                <th class="pb-3 pr-4">Installs</th>
                                <th class="pb-3 pr-4">Visibility</th>
                                <th class="pb-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($templates as $tpl)
                                <tr>
                                    <td class="py-3 pr-4 font-medium text-slate-900">{{ $tpl->name }}</td>
                                    <td class="py-3 pr-4 text-slate-700">{{ $tpl->industry }}</td>
                                    <td class="py-3 pr-4 text-slate-700">{{ $tpl->installed_agents_count }}</td>
                                    <td class="py-3 pr-4">
                                        <span
                                            class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $tpl->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $tpl->is_active ? 'Published' : 'Hidden' }}
                                        </span>
                                    </td>
                                    <td class="py-3 text-right">
                                        <button type="button" wire:click="toggleTemplateStatus({{ $tpl->id }})"
                                            class="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            {{ $tpl->is_active ? 'Hide' : 'Publish' }}
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Product Installations by Account</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Which workspaces and owners installed each agent product, along with activation and purchase status.
                        </p>
                    </div>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Client Account</th>
                                <th class="pb-3 pr-4">Account Owner</th>
                                <th class="pb-3 pr-4">Installed Agent</th>
                                <th class="pb-3 pr-4">Product Template</th>
                                <th class="pb-3 pr-4">Purchase / Plan</th>
                                <th class="pb-3 pr-4">Status</th>
                                <th class="pb-3">Installed</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($installedAgents as $agent)
                                @php
                                    $accountOwner = $agent->business?->users?->first(
                                        fn ($u) => $u->pivot?->role === \App\Enums\BusinessRole::Owner->value
                                    );
                                @endphp
                                <tr>
                                    <td class="py-3 pr-4 font-medium text-slate-900">{{ $agent->business?->name ?? '—' }}</td>
                                    <td class="py-3 pr-4 text-xs text-slate-700">
                                        @if ($accountOwner)
                                            <div>{{ $accountOwner->name }}</div>
                                            <div class="text-slate-400">{{ $accountOwner->email }}</div>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 text-slate-700">{{ $agent->name }}</td>
                                    <td class="py-3 pr-4 text-slate-600">{{ $agent->template?->name ?? 'Custom Agent' }}</td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700">
                                            Pre-Billing
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 text-xs font-medium text-slate-800">{{ $agent->status->label() }}</td>
                                    <td class="py-3 text-xs text-slate-500">{{ ($agent->activated_at ?? $agent->created_at)?->format('M j, Y') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-4 text-center text-sm text-slate-500">No products installed across
                                        workspaces yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @else
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Registered Users &amp; Installed Products</h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Platform accounts, workspace memberships, account onboarding state, and installed agent products.
                    </p>
                </div>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">User</th>
                            <th class="pb-3 pr-4">Account Type</th>
                            <th class="pb-3 pr-4">Password State</th>
                            <th class="pb-3 pr-4">Workspaces &amp; Roles</th>
                            <th class="pb-3 pr-4">Installed Products</th>
                            <th class="pb-3">Joined</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($users as $u)
                            @php
                                $userProducts = $u->businesses
                                    ->flatMap(fn ($b) => $b->installedAgents)
                                    ->map(fn ($agent) => $agent->template?->name ?? $agent->name)
                                    ->unique()
                                    ->values();
                            @endphp
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">{{ $u->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $u->email }}</div>
                                </td>
                                <td class="py-3 pr-4">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $u->isSuperAdmin() ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $u->isSuperAdmin() ? 'Platform Admin' : 'Client User' }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-xs">
                                    @if ($u->must_change_password)
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800">Temp Password</span>
                                    @else
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-medium text-emerald-800">Active</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-xs text-slate-600">
                                    @forelse ($u->businesses as $b)
                                        <span class="mb-1 mr-1.5 inline-block rounded bg-slate-100 px-2 py-0.5">
                                            {{ $b->name }} ({{ $b->pivot->role }})
                                        </span>
                                    @empty
                                        <span>—</span>
                                    @endforelse
                                </td>
                                <td class="py-3 pr-4 text-xs text-slate-600">
                                    @forelse ($userProducts as $productName)
                                        <span class="mb-1 mr-1.5 inline-block rounded bg-emerald-50 px-2 py-0.5 text-emerald-800">
                                            {{ $productName }}
                                        </span>
                                    @empty
                                        <span class="text-slate-400">None</span>
                                    @endforelse
                                </td>
                                <td class="py-3 text-xs text-slate-500">{{ $u->created_at?->format('M j, Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>