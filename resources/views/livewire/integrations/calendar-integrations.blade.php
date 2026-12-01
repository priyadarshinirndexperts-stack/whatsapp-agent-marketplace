<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Calendar &amp; Integrations</h1>
        <p class="mt-1 text-sm text-slate-600">
            Connect Google Calendar or external calendar feeds so offline bookings automatically block conflicting WhatsApp slots.
        </p>
    </div>

    @if ($statusMessage || session('calendar_status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage ?? session('calendar_status') }}
        </div>
    @endif

    @if ($errorMessage || session('calendar_error'))
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            {{ $errorMessage ?? session('calendar_error') }}
        </div>
    @endif

    @if ($hoursStatus)
        @php
            $bookingReady = $hoursStatus['schedule'] !== null && $hasCalendar;
        @endphp
        <section class="rounded-xl border p-5 text-sm {{ $bookingReady ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900' }}">
            <h2 class="font-semibold">
                {{ $bookingReady ? 'Your agent can book appointments' : 'Your agent passes booking requests to your team' }}
            </h2>

            <ul class="mt-2 space-y-1 text-xs">
                <li>
                    <strong>Opening hours:</strong>
                    @if ($hoursStatus['schedule'])
                        {{ $hoursStatus['schedule']->describe() }}
                        @if ($hoursStatus['sources'] !== [])
                            (from {{ implode(', ', $hoursStatus['sources']) }})
                        @endif
                    @elseif ($hoursStatus['state'] === \App\Domains\Integrations\Services\BookingRules::CONFLICT)
                        Your approved data gives different hours. Correct it in the <a href="{{ route('knowledge.index') }}" wire:navigate class="font-medium underline">Knowledge Hub</a>.
                    @elseif ($hoursStatus['state'] === \App\Domains\Integrations\Services\BookingRules::UNREADABLE)
                        Could not be read just now. Refresh this page in a few minutes.
                    @else
                        Not found in your approved data. Import your website or add your hours in the <a href="{{ route('knowledge.index') }}" wire:navigate class="font-medium underline">Knowledge Hub</a>.
                    @endif
                </li>
                <li>
                    <strong>Calendar:</strong>
                    {{ $hasCalendar ? 'Connected. Busy times are never booked.' : 'Not connected. Connect one below.' }}
                </li>
                <li><strong>Time zone:</strong> {{ $business->timezone ?: 'UTC' }}</li>
            </ul>
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
        <!-- Google Calendar 2-Way OAuth -->
        <section x-data="{ showGoogleHelp: false }" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-sky-50 text-sm font-bold text-sky-700">G</span>
                        <div>
                            <div class="flex items-center gap-1.5">
                                <h2 class="text-base font-semibold text-slate-900">Google Calendar (2-Way Sync)</h2>
                                <button
                                    type="button"
                                    @click="showGoogleHelp = !showGoogleHelp"
                                    :aria-expanded="showGoogleHelp.toString()"
                                    aria-label="How to set up Google Calendar 2-way sync"
                                    title="Setup instructions"
                                    class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-slate-300 bg-slate-50 text-slate-500 transition hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 6.94a.75.75 0 11-1.061-1.061 3 3 0 112.871 5.026v.345a.75.75 0 01-1.5 0v-.5c0-.72.57-1.172 1.081-1.287A1.5 1.5 0 108.94 6.94zM10 15a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500">Real-time free/busy conflict check + automatic event creation</p>
                        </div>
                    </div>
                    @if ($googleIntegration)
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">Connected</span>
                    @elseif ($googleOAuthConfigured)
                        <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-800">Ready</span>
                    @endif
                </div>

                <p class="text-xs leading-relaxed text-slate-600">
                    When connected, busy events and blocked dates on Google Calendar immediately prevent overlapping WhatsApp bookings, and confirmed WhatsApp bookings push straight onto your calendar.
                </p>

                <div
                    x-show="showGoogleHelp"
                    x-transition
                    style="display: none;"
                    class="space-y-2.5 rounded-lg border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600"
                >
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-semibold text-slate-800">How to get a Google Client ID &amp; Secret</p>
                        <button type="button" @click="showGoogleHelp = false" class="text-[11px] font-medium text-slate-500 hover:text-slate-700">Hide</button>
                    </div>
                    <ol class="list-decimal space-y-1 pl-4">
                        <li>Open <strong>Google Cloud Console</strong> and create or select a project.</li>
                        <li>Enable the <strong>Google Calendar API</strong> under <em>APIs &amp; Services &rarr; Library</em>.</li>
                        <li>Go to <em>APIs &amp; Services &rarr; Credentials &rarr; Create Credentials &rarr; OAuth client ID</em> (Web application).</li>
                        <li>Add this exact <strong>Authorized redirect URI</strong>:<br>
                            <code class="mt-0.5 inline-block break-all rounded bg-white px-1.5 py-0.5 text-[11px] text-slate-800">{{ $googleRedirectUri }}</code>
                        </li>
                        <li>Click <strong>Set Up Google OAuth</strong> below, paste your <strong>Client ID</strong> and <strong>Client Secret</strong>, and save.</li>
                    </ol>
                </div>
            </div>

            <div class="mt-5 space-y-4 border-t border-slate-100 pt-4">
                @if (! $canManage)
                    <p class="text-xs text-amber-800">Ask a workspace Owner or Admin to manage Google Calendar connections.</p>
                @else
                    @if ($googleIntegration)
                        <div class="flex flex-wrap items-center justify-between gap-3 text-xs text-slate-700">
                            <span>Synced calendar: <strong>{{ data_get($googleIntegration->settings, 'calendar_summary', 'Primary Calendar') }}</strong></span>
                            <div class="flex items-center gap-3">
                                <button
                                    type="button"
                                    wire:click="$toggle('showGoogleAppForm')"
                                    class="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline"
                                >
                                    {{ $showGoogleAppForm ? 'Hide Credentials' : 'App Credentials' }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="disconnectCalendar('{{ \App\Domains\Integrations\Services\ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR }}')"
                                    class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50"
                                >
                                    Disconnect
                                </button>
                            </div>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs">
                            @if ($googleCalendars === [])
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-slate-600">Bookings kept in a different calendar?</span>
                                    <button type="button" wire:click="loadGoogleCalendars" wire:loading.attr="disabled" wire:target="loadGoogleCalendars" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50">
                                        Choose calendar
                                    </button>
                                </div>
                            @else
                                <label for="selectedGoogleCalendar" class="block font-medium text-slate-700">Calendar to check and add bookings to</label>
                                <div class="mt-1.5 flex flex-col gap-2 sm:flex-row">
                                    <select id="selectedGoogleCalendar" wire:model="selectedGoogleCalendar" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        @foreach ($googleCalendars as $calendarId => $calendarName)
                                            <option value="{{ $calendarId }}">{{ $calendarName }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" wire:click="saveGoogleCalendarSelection" class="shrink-0 rounded-lg bg-slate-900 px-3 py-2 font-medium text-white hover:bg-slate-800">
                                        Use this calendar
                                    </button>
                                </div>
                            @endif
                        </div>
                    @elseif ($googleOAuthConfigured)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <a
                                href="{{ route('integrations.google.connect') }}"
                                class="inline-flex items-center rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white shadow-sm hover:bg-emerald-700"
                            >
                                Connect Google Calendar &rarr;
                            </a>
                            <button
                                type="button"
                                wire:click="$toggle('showGoogleAppForm')"
                                class="text-xs font-medium text-slate-500 hover:text-slate-800 hover:underline"
                            >
                                {{ $showGoogleAppForm ? 'Hide Credentials' : ($hasWorkspaceGoogleApp ? 'Edit App Credentials' : 'Use Custom Client ID & Secret') }}
                            </button>
                        </div>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <button
                                type="button"
                                wire:click="$toggle('showGoogleAppForm')"
                                class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800"
                            >
                                {{ $showGoogleAppForm ? 'Hide Setup Form' : 'Set Up Google OAuth' }}
                            </button>
                            <span class="text-xs text-slate-500">Add your Client ID &amp; Secret to enable 1-click sign-in</span>
                        </div>
                    @endif

                    @if ($showGoogleAppForm || $errors->hasAny(['googleClientId', 'googleClientSecret']))
                        <form wire:submit="saveGoogleOAuthApp" autocomplete="off" class="space-y-3 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-slate-800">
                                    {{ $hasWorkspaceGoogleApp ? 'Workspace Google OAuth Credentials' : 'Enter Google OAuth Credentials' }}
                                </p>
                                <button type="button" wire:click="$set('showGoogleAppForm', false)" class="text-[11px] font-medium text-slate-500 hover:text-slate-700">
                                    Close
                                </button>
                            </div>

                            <div>
                                <label for="googleClientId" class="block text-[11px] font-medium text-slate-700">Google Client ID</label>
                                <input
                                    id="googleClientId"
                                    name="oauth_client_id"
                                    type="text"
                                    autocomplete="off"
                                    data-lpignore="true"
                                    data-1p-ignore="true"
                                    wire:model="googleClientId"
                                    placeholder="1234567890-abcdef.apps.googleusercontent.com"
                                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                >
                                @error('googleClientId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div x-data="{ revealSecret: false }">
                                <div class="flex items-center justify-between">
                                    <label for="googleClientSecret" class="block text-[11px] font-medium text-slate-700">Google Client Secret</label>
                                    @if ($hasWorkspaceGoogleSecret)
                                        <span class="text-[11px] font-medium text-emerald-700">Saved (encrypted)</span>
                                    @endif
                                </div>
                                <div class="relative mt-1">
                                    <input
                                        id="googleClientSecret"
                                        name="oauth_client_secret"
                                        type="text"
                                        autocomplete="off"
                                        data-lpignore="true"
                                        data-1p-ignore="true"
                                        :style="revealSecret ? '' : '-webkit-text-security: disc;'"
                                        wire:model="googleClientSecret"
                                        placeholder="{{ $hasWorkspaceGoogleSecret ? 'Leave blank to keep existing secret' : 'GOCSPX-...' }}"
                                        class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-3 pr-14 text-xs"
                                    >
                                    <button
                                        type="button"
                                        @click="revealSecret = !revealSecret"
                                        class="absolute inset-y-0 right-2 text-[11px] font-medium text-slate-500 hover:text-slate-800"
                                    >
                                        <span x-text="revealSecret ? 'Hide' : 'Show'">Show</span>
                                    </button>
                                </div>
                                @error('googleClientSecret') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label class="block text-[11px] font-medium text-slate-600">Authorized Redirect URI (copy into Google Cloud Console)</label>
                                <input
                                    type="text"
                                    readonly
                                    value="{{ $googleRedirectUri }}"
                                    onclick="this.select()"
                                    class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-mono text-[11px] text-slate-600"
                                >
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                                    Save Credentials
                                </button>
                                @if ($hasWorkspaceGoogleApp)
                                    <button
                                        type="button"
                                        wire:click="clearGoogleOAuthApp"
                                        class="text-xs font-medium text-rose-700 hover:underline"
                                    >
                                        Clear Custom Credentials
                                    </button>
                                @endif
                            </div>
                        </form>
                    @endif
                @endif
            </div>
        </section>

        <!-- Private iCal Feed (.ics) -->
        <section x-data="{ showIcalHelp: false }" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-xs font-bold text-emerald-700">.ics</span>
                        <div>
                            <div class="flex items-center gap-1.5">
                                <h2 class="text-base font-semibold text-slate-900">Private Calendar Feed (iCal URL)</h2>
                                <button
                                    type="button"
                                    @click="showIcalHelp = !showIcalHelp"
                                    :aria-expanded="showIcalHelp.toString()"
                                    aria-label="How to set up your iCal URL"
                                    title="Setup instructions"
                                    class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-slate-300 bg-slate-50 text-slate-500 transition hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-700"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 6.94a.75.75 0 11-1.061-1.061 3 3 0 112.871 5.026v.345a.75.75 0 01-1.5 0v-.5c0-.72.57-1.172 1.081-1.287A1.5 1.5 0 108.94 6.94zM10 15a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500">Works with Google Calendar, Outlook, and Apple Calendar</p>
                        </div>
                    </div>
                    @if ($icalIntegration)
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">Syncing</span>
                    @endif
                </div>

                <p class="text-xs leading-relaxed text-slate-600">
                    Paste your calendar's <em>Secret address in iCal format</em> below so busy events automatically block conflicting WhatsApp slots.
                </p>

                <div
                    x-show="showIcalHelp"
                    x-transition
                    style="display: none;"
                    class="space-y-3 rounded-lg border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600"
                >
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-semibold text-slate-800">How to get your Google Calendar iCal link</p>
                        <button
                            type="button"
                            @click="showIcalHelp = false"
                            class="text-[11px] font-medium text-slate-500 hover:text-slate-700"
                        >
                            Hide
                        </button>
                    </div>
                    <ol class="list-decimal space-y-1 pl-4">
                        <li>Open <strong>Google Calendar</strong> on a desktop browser (not the mobile app).</li>
                        <li>Click the <strong>Settings gear</strong> icon in the top-right corner, then click <strong>Settings</strong>.</li>
                        <li>In the left sidebar under <strong>Settings for my calendars</strong>, select the calendar you use for bookings.</li>
                        <li>Scroll down to <strong>Integrate calendar</strong> and copy the <strong>Secret address in iCal format</strong> (a private link ending in <code class="rounded bg-white px-1 py-0.5 text-[11px] text-slate-700">.ics</code>).</li>
                        <li>Paste that link in the field below and click <strong>Save &amp; Sync</strong>.</li>
                    </ol>

                    <div class="border-t border-slate-200 pt-2.5">
                        <p class="font-semibold text-slate-800">How blocking works</p>
                        <ul class="mt-1 list-disc space-y-1 pl-4">
                            <li>Any event marked <strong>Busy</strong> blocks overlapping WhatsApp booking slots automatically.</li>
                            <li>A full-day event marked <strong>Busy</strong> blocks the entire day.</li>
                            <li>Events marked <strong>Free</strong> (such as reminders or holidays set to Free) will not block bookings.</li>
                        </ul>
                    </div>

                    <div class="border-t border-slate-200 pt-2.5 text-[11px] text-slate-500">
                        <p>
                            <strong>Using Outlook or Apple Calendar?</strong>
                            In <strong>Outlook</strong>, go to <em>Settings &rarr; Calendar &rarr; Shared calendars &rarr; Publish a calendar</em> and copy the <strong>ICS link</strong>.
                            In <strong>Apple iCloud Calendar</strong>, turn on <em>Public Calendar</em>, copy the link, and replace <code class="rounded bg-white px-1 py-0.5">webcal://</code> with <code class="rounded bg-white px-1 py-0.5">https://</code>.
                        </p>
                        <p class="mt-1">
                            <strong>Privacy tip:</strong> You do not need to make your Google Calendar public. Treat your secret <code class="rounded bg-white px-1 py-0.5">.ics</code> link like a password and never share it publicly.
                        </p>
                    </div>
                </div>
            </div>

            @if ($canManage)
                <form wire:submit="saveIcalFeed" class="mt-5 space-y-3 border-t border-slate-100 pt-4">
                    <div class="flex flex-wrap gap-2">
                        <input
                            id="icalFeedUrl"
                            type="url"
                            wire:model="icalFeedUrl"
                            placeholder="https://calendar.google.com/calendar/ical/.../basic.ics"
                            class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                        >
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                            Save &amp; Sync
                        </button>
                        @if ($icalIntegration)
                            <button
                                type="button"
                                wire:click="disconnectCalendar('{{ \App\Domains\Integrations\Services\ExternalCalendarService::PROVIDER_ICAL_FEED }}')"
                                class="rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-medium text-rose-700 hover:bg-rose-50"
                            >
                                Remove
                            </button>
                        @endif
                    </div>
                    @error('icalFeedUrl') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                </form>
            @endif
        </section>
    </div>

    <section class="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-5">
        <h3 class="text-sm font-semibold text-slate-800">More Third-Party Connectors</h3>
        <p class="mt-1 text-xs text-slate-600">
            Need your WhatsApp chat button for websites? Manage it under
            <a href="{{ route('integrations.index') }}" wire:navigate class="font-medium text-emerald-700 hover:underline">Website Widget</a>.
            Additional direct connectors (Cal.com, Calendly, and CRM pipelines) can be added here cleanly later without changing your agents.
        </p>
    </section>
</div>
