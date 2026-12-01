<div class="space-y-8">
    <div class="flex flex-col justify-between gap-4 rounded-xl border border-slate-800 bg-slate-900 p-6 text-white shadow-sm sm:flex-row sm:items-center">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-400">Single Platform Super Admin</p>
            <h1 class="mt-1 text-2xl font-semibold">All Platform Data &amp; Operations</h1>
            <p class="mt-1 text-sm text-slate-300">
                Central visibility across all client businesses, users, WhatsApp lines, webhook events, agents, and outcomes.
            </p>
        </div>

        <div class="w-full sm:w-64">
            <input
                type="search"
                wire:model.live.debounce.250ms="search"
                placeholder="Filter businesses or users..."
                class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-white placeholder-slate-400 focus:border-emerald-500 focus:outline-none"
            >
        </div>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <!-- Platform-wide KPIs -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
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
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Appointments / Outcomes</p>
            <p class="mt-1.5 text-2xl font-semibold text-slate-900">{{ $stats['appointments'] }}</p>
            <p class="text-xs text-slate-500">{{ $stats['task_runs'] }} agent task run(s)</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Webhook Events</p>
            <p class="mt-1.5 text-2xl font-semibold text-slate-900">{{ $stats['webhook_events'] }}</p>
            <p class="text-xs text-slate-500">Platform-wide Meta events</p>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        @foreach ([
            'businesses' => 'All Businesses',
            'agents' => 'Agents & Marketplace',
            'whatsapp' => 'WhatsApp & Webhooks',
            'activity' => 'Bookings & Task Runs',
            'users' => 'All Users',
            'settings' => 'Integrations Setup',
        ] as $key => $label)
            <button
                type="button"
                wire:click="setTab('{{ $key }}')"
                class="rounded-lg px-3.5 py-2 text-xs font-medium transition {{ $tab === $key ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($tab === 'businesses')
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">All Client Workspaces</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Business</th>
                            <th class="pb-3 pr-4">Industry</th>
                            <th class="pb-3 pr-4">Members</th>
                            <th class="pb-3 pr-4">WhatsApp</th>
                            <th class="pb-3 pr-4">Agents</th>
                            <th class="pb-3 pr-4">Knowledge</th>
                            <th class="pb-3">Bookings</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($businesses as $biz)
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">{{ $biz->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $biz->slug }}</div>
                                </td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->industry ?? '—' }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->users_count }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->whatsapp_accounts_count }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->installed_agents_count }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $biz->knowledge_sources_count }}</td>
                                <td class="py-3 text-slate-700">{{ $biz->appointments_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @elseif ($tab === 'whatsapp')
        <div class="space-y-6">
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
                                    <td colspan="5" class="py-4 text-center text-sm text-slate-500">No WhatsApp lines connected yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Recent Platform Webhook Events</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Received</th>
                                <th class="pb-3 pr-4">Business</th>
                                <th class="pb-3 pr-4">Phone Number ID</th>
                                <th class="pb-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($webhookEvents as $evt)
                                <tr>
                                    <td class="py-2.5 pr-4 text-xs text-slate-600">{{ $evt->created_at?->diffForHumans() }}</td>
                                    <td class="py-2.5 pr-4 text-xs text-slate-800">{{ $evt->whatsappAccount?->business?->name ?? 'Unmatched' }}</td>
                                    <td class="py-2.5 pr-4 font-mono text-xs text-slate-600">{{ $evt->phone_number_id ?? '—' }}</td>
                                    <td class="py-2.5 text-xs font-medium text-slate-800">{{ $evt->status->value }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-4 text-center text-sm text-slate-500">No webhook events logged yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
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
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $tpl->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                            {{ $tpl->is_active ? 'Published' : 'Hidden' }}
                                        </span>
                                    </td>
                                    <td class="py-3 text-right">
                                        <button
                                            type="button"
                                            wire:click="toggleTemplateStatus({{ $tpl->id }})"
                                            class="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                        >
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
                <h2 class="text-base font-semibold text-slate-900">All Client Installed Agents</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Business</th>
                                <th class="pb-3 pr-4">Agent Name</th>
                                <th class="pb-3 pr-4">Template</th>
                                <th class="pb-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($installedAgents as $agent)
                                <tr>
                                    <td class="py-3 pr-4 font-medium text-slate-900">{{ $agent->business?->name ?? '—' }}</td>
                                    <td class="py-3 pr-4 text-slate-700">{{ $agent->name }}</td>
                                    <td class="py-3 pr-4 text-slate-600">{{ $agent->template?->name ?? '—' }}</td>
                                    <td class="py-3 text-xs font-medium text-slate-800">{{ $agent->status->label() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-4 text-center text-sm text-slate-500">No agents installed across workspaces yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @elseif ($tab === 'activity')
        <div class="space-y-6">
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">All Appointments &amp; Bookings Across Platform</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Ref</th>
                                <th class="pb-3 pr-4">Business</th>
                                <th class="pb-3 pr-4">Patient / Contact</th>
                                <th class="pb-3 pr-4">Service</th>
                                <th class="pb-3 pr-4">Schedule</th>
                                <th class="pb-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($appointments as $apt)
                                <tr>
                                    <td class="py-2.5 pr-4 font-mono text-xs font-semibold text-emerald-700">{{ $apt->reference_code }}</td>
                                    <td class="py-2.5 pr-4 font-medium text-slate-900">{{ $apt->business?->name ?? '—' }}</td>
                                    <td class="py-2.5 pr-4 text-slate-700">{{ $apt->patient_name }}</td>
                                    <td class="py-2.5 pr-4 text-slate-700">{{ $apt->service_name }}</td>
                                    <td class="py-2.5 pr-4 text-xs text-slate-600">{{ $apt->scheduled_date?->format('Y-m-d') }} {{ $apt->scheduled_time }}</td>
                                    <td class="py-2.5 text-xs font-medium text-slate-800">{{ $apt->status->label() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-4 text-center text-sm text-slate-500">No appointments booked yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Recent Agent Task Runs</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Business</th>
                                <th class="pb-3 pr-4">Agent</th>
                                <th class="pb-3 pr-4">Task</th>
                                <th class="pb-3 pr-4">External Ref</th>
                                <th class="pb-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($taskRuns as $run)
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium text-slate-900">{{ $run->business?->name ?? '—' }}</td>
                                    <td class="py-2.5 pr-4 text-slate-700">{{ $run->installedAgent?->name ?? '—' }}</td>
                                    <td class="py-2.5 pr-4 text-xs text-slate-600">{{ $run->task_key }}</td>
                                    <td class="py-2.5 pr-4 font-mono text-xs text-emerald-700">{{ $run->verified_external_ref ?? '—' }}</td>
                                    <td class="py-2.5 text-xs font-medium text-slate-800">{{ $run->status->label() }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-4 text-center text-sm text-slate-500">No task runs recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @elseif ($tab === 'settings')
        <section x-data="{ showAdminGoogleHelp: false }" class="max-w-3xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-1.5">
                        <h2 class="text-base font-semibold text-slate-900">Platform Google Calendar OAuth App</h2>
                        <button
                            type="button"
                            @click="showAdminGoogleHelp = !showAdminGoogleHelp"
                            :aria-expanded="showAdminGoogleHelp.toString()"
                            aria-label="How to create Google Calendar OAuth credentials"
                            title="Setup instructions"
                            class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-slate-300 bg-slate-50 text-slate-500 transition hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-700"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 6.94a.75.75 0 11-1.061-1.061 3 3 0 112.871 5.026v.345a.75.75 0 01-1.5 0v-.5c0-.72.57-1.172 1.081-1.287A1.5 1.5 0 108.94 6.94zM10 15a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        Configure once here to enable 1-click Google Calendar sign-in across every client workspace (no code or server file edits needed).
                    </p>
                </div>

                @if ($platformGoogleSecretSaved && trim($googleClientId) !== '')
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">Enabled</span>
                @endif
            </div>

            <div
                x-show="showAdminGoogleHelp"
                x-transition
                style="display: none;"
                class="mt-4 space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600"
            >
                <div class="flex items-start justify-between gap-2">
                    <p class="font-semibold text-slate-800">Google Cloud Console Setup Steps</p>
                    <button type="button" @click="showAdminGoogleHelp = false" class="text-[11px] font-medium text-slate-500 hover:text-slate-700">Hide</button>
                </div>
                <ol class="list-decimal space-y-1 pl-4">
                    <li>Open <strong>Google Cloud Console</strong> and create or select your platform project.</li>
                    <li>Enable <strong>Google Calendar API</strong> under <em>APIs &amp; Services &rarr; Library</em>.</li>
                    <li>Go to <em>Credentials &rarr; Create Credentials &rarr; OAuth client ID</em> (Web application).</li>
                    <li>Under <strong>Authorized redirect URIs</strong>, add:<br>
                        <code class="mt-0.5 inline-block break-all rounded bg-white px-1.5 py-0.5 text-[11px] text-slate-800">{{ $defaultGoogleRedirectUri }}</code>
                    </li>
                    <li>Paste your <strong>Client ID</strong> and <strong>Client Secret</strong> below and save.</li>
                </ol>
            </div>

            <form wire:submit="saveGoogleOAuthSettings" autocomplete="off" class="mt-5 space-y-4">
                <div>
                    <label for="adminGoogleClientId" class="block text-xs font-medium text-slate-700">Google Client ID</label>
                    <input
                        id="adminGoogleClientId"
                        name="platform_oauth_client_id"
                        type="text"
                        autocomplete="off"
                        data-lpignore="true"
                        data-1p-ignore="true"
                        wire:model="googleClientId"
                        placeholder="1234567890-abcdef.apps.googleusercontent.com"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                    @error('googleClientId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div x-data="{ revealAdminSecret: false }">
                    <div class="flex items-center justify-between">
                        <label for="adminGoogleClientSecret" class="block text-xs font-medium text-slate-700">Google Client Secret</label>
                        @if ($platformGoogleSecretSaved)
                            <span class="text-xs font-medium text-emerald-700">Saved (encrypted)</span>
                        @endif
                    </div>
                    <div class="relative mt-1">
                        <input
                            id="adminGoogleClientSecret"
                            name="platform_oauth_client_secret"
                            type="text"
                            autocomplete="off"
                            data-lpignore="true"
                            data-1p-ignore="true"
                            :style="revealAdminSecret ? '' : '-webkit-text-security: disc;'"
                            wire:model="googleClientSecret"
                            placeholder="{{ $platformGoogleSecretSaved ? 'Leave blank to keep existing secret' : 'GOCSPX-...' }}"
                            class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-3 pr-16 text-sm"
                        >
                        <button
                            type="button"
                            @click="revealAdminSecret = !revealAdminSecret"
                            class="absolute inset-y-0 right-3 text-xs font-medium text-slate-500 hover:text-slate-800"
                        >
                            <span x-text="revealAdminSecret ? 'Hide' : 'Show'">Show</span>
                        </button>
                    </div>
                    @error('googleClientSecret') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="adminGoogleRedirectUri" class="block text-xs font-medium text-slate-700">
                        Custom Redirect URI <span class="font-normal text-slate-500">(optional — defaults to {{ $defaultGoogleRedirectUri }})</span>
                    </label>
                    <input
                        id="adminGoogleRedirectUri"
                        type="url"
                        wire:model="googleRedirectUri"
                        placeholder="{{ $defaultGoogleRedirectUri }}"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                    @error('googleRedirectUri') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                        Save Platform Google OAuth
                    </button>

                    @if ($platformGoogleSecretSaved || trim($googleClientId) !== '')
                        <button
                            type="button"
                            wire:click="clearGoogleOAuthSettings"
                            class="text-xs font-medium text-rose-700 hover:underline"
                        >
                            Clear Saved Credentials
                        </button>
                    @endif
                </div>
            </form>
        </section>
    @else
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">All Registered Users</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Name</th>
                            <th class="pb-3 pr-4">Email</th>
                            <th class="pb-3 pr-4">Type</th>
                            <th class="pb-3">Workspaces &amp; Roles</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($users as $u)
                            <tr>
                                <td class="py-3 pr-4 font-medium text-slate-900">{{ $u->name }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $u->email }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $u->isSuperAdmin() ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $u->isSuperAdmin() ? 'Platform Admin' : 'Client User' }}
                                    </span>
                                </td>
                                <td class="py-3 text-xs text-slate-600">
                                    @forelse ($u->businesses as $b)
                                        <span class="mr-2 inline-block rounded bg-slate-100 px-2 py-0.5">
                                            {{ $b->name }} ({{ $b->pivot->role }})
                                        </span>
                                    @empty
                                        <span>—</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
