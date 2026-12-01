<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Website Widget</h1>
        <p class="mt-1 text-sm text-slate-600">
            Add WhatsApp to your website in 1 minute.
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

    {{-- Future enhancement: Website API Key banner hidden until Website Forms API & CRM Sync is enabled
    @if ($plainApiKey)
        <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-4" x-data="{ copied: false }">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-emerald-900">Copy Your New Website API Key Now</p>
                <button
                    type="button"
                    @click="navigator.clipboard.writeText(@js($plainApiKey)); copied = true; setTimeout(() => copied = false, 2000)"
                    class="rounded-md bg-emerald-700 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-emerald-800"
                >
                    <span x-text="copied ? 'Copied!' : 'Copy Key'"></span>
                </button>
            </div>
            <p class="mt-1 text-xs text-emerald-800">For security, this secret key will not be shown again after you leave this page.</p>
            <code class="mt-2 block overflow-x-auto rounded-lg bg-slate-900 px-3 py-2 font-mono text-xs text-emerald-300">{{ $plainApiKey }}</code>
        </div>
    @endif
    --}}

    {{-- Step-by-Step No-Code Website WhatsApp Button (For Owners/Admins) --}}
    @if ($business && $canManage)
        @php
            $keyPrefix = data_get($websiteIntegration?->settings, 'key_prefix');
            $widgetTag = '<script src="'.route('widget.whatsapp.js', $business->slug).'" async></script>';
            $apiEndpoint = url('/api/v1/websites/leads');
            $effectivePhone = (string) ($connectedAccount?->display_phone_number ?: data_get($websiteIntegration?->settings, 'widget_phone', ''));
            $hasConnectedPhone = $connectedAccount !== null && preg_replace('/[^\d]/', '', $effectivePhone) !== '';
        @endphp

        <section id="website-kit" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-6" x-data="{ copiedWidget: false }">
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-base font-semibold text-slate-900">Add WhatsApp to Your Website</h2>
                    </div>
                </div>

                @if ($hasConnectedPhone)
                    <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium text-emerald-800">
                        <span class="h-2 w-2 rounded-full bg-emerald-600"></span>
                        Ready ({{ $effectivePhone }})
                    </span>
                @elseif ($connectedAccount)
                    <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-900">
                        <span class="h-2 w-2 rounded-full bg-amber-600"></span>
                        Enter WhatsApp Number in Step 1
                    </span>
                @else
                    <a href="{{ route('whatsapp.accounts') }}" wire:navigate class="inline-flex w-fit items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-900 hover:bg-amber-200">
                        <span class="h-2 w-2 rounded-full bg-amber-600"></span>
                        Connect WhatsApp First &rarr;
                    </a>
                @endif
            </div>

            <div class="grid gap-5 lg:grid-cols-2">
                {{-- Step 1: Set Number & Greeting --}}
                <form wire:submit="saveWebsiteSettings" class="flex flex-col justify-between space-y-4 rounded-xl border border-slate-200 bg-slate-50 p-5">
                    <div class="space-y-3">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-700">Step 1 &middot; WhatsApp Number &amp; Greeting</p>

                        <div>
                            <label for="widgetPhone" class="block text-xs font-medium text-slate-700">Public WhatsApp Number (with country code)</label>
                            <input
                                id="widgetPhone"
                                type="text"
                                wire:model="widgetPhone"
                                placeholder="+15551234567"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            >
                            <p class="mt-1 text-[11px] text-slate-500">Required if Meta did not return a display number automatically.</p>
                            @error('widgetPhone') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label for="widgetGreeting" class="block text-xs font-medium text-slate-700">Visitor Welcome Message</label>
                                <a href="{{ route('templates.index') }}" wire:navigate class="text-[11px] font-medium text-emerald-700 hover:underline">
                                    Pick from Message Templates &rarr;
                                </a>
                            </div>
                            <input
                                id="widgetGreeting"
                                type="text"
                                wire:model="widgetGreeting"
                                placeholder="Hi, I visited your website and need assistance."
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            >
                            @error('widgetGreeting') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label for="widgetButtonLabel" class="block text-xs font-medium text-slate-700">Button Text</label>
                                <input
                                    id="widgetButtonLabel"
                                    type="text"
                                    wire:model="widgetButtonLabel"
                                    placeholder="WhatsApp Us"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm"
                                >
                                @error('widgetButtonLabel') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="widgetPosition" class="block text-xs font-medium text-slate-700">Corner</label>
                                <select id="widgetPosition" wire:model="widgetPosition" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm">
                                    <option value="right">Bottom Right</option>
                                    <option value="left">Bottom Left</option>
                                </select>
                            </div>
                            <div>
                                <label for="widgetColor" class="block text-xs font-medium text-slate-700">Button Color</label>
                                <input
                                    id="widgetColor"
                                    type="color"
                                    wire:model="widgetColor"
                                    class="mt-1 block h-9 w-full cursor-pointer rounded-lg border border-slate-300 bg-white p-1"
                                >
                                @error('widgetColor') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    <div>
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                            Save Button Settings
                        </button>
                    </div>
                </form>

                {{-- Step 2: Copy & Paste One Line --}}
                <div class="flex flex-col justify-between space-y-4 rounded-xl border border-emerald-200 bg-emerald-50/40 p-5">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-800">Step 2 &middot; Copy &amp; Paste on Your Website</p>
                            <button
                                type="button"
                                @click="navigator.clipboard.writeText(@js($widgetTag)); copiedWidget = true; setTimeout(() => copiedWidget = false, 2000)"
                                class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700"
                            >
                                <span x-text="copiedWidget ? 'Copied!' : 'Copy Website Code'"></span>
                            </button>
                        </div>

                        <code class="block overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-xs text-emerald-300">{{ $widgetTag }}</code>

                        @if (str_contains($widgetTag, '127.0.0.1') || str_contains($widgetTag, 'localhost'))
                            <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-900">
                                Localhost URL detected: this script works on your own PC during development, and will automatically switch to your public HTTPS domain once hosted live.
                            </p>
                        @endif

                        <p class="text-xs leading-relaxed text-slate-600">
                            Paste this single script tag before <code class="rounded bg-white px-1">&lt;/body&gt;</code> in your website's global footer or snippet manager—compatible with WordPress, Shopify, CodeIgniter, React, and any custom HTML site.
                        </p>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- Appointments & Built-in Scheduler Table --}}
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Bookings &amp; Appointments</h2>
                <p class="mt-0.5 text-xs text-slate-500">Requests booked by your AI agent are tracked here to prevent double-bookings.</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="w-fit rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">Built-in Scheduler Active</span>
                <a href="{{ route('appointments.index') }}" wire:navigate class="text-xs font-medium text-emerald-700 hover:underline">
                    Manage all &rarr;
                </a>
            </div>
        </div>

        @if ($appointments->isEmpty())
            <p class="mt-4 text-sm text-slate-500">No appointments booked yet. Bookings coordinated by your WhatsApp agent will appear here.</p>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Ref</th>
                            <th class="pb-3 pr-4">Patient</th>
                            <th class="pb-3 pr-4">Service</th>
                            <th class="pb-3 pr-4">Date &amp; Time</th>
                            <th class="pb-3 pr-4">Status</th>
                            <th class="pb-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($appointments as $apt)
                            <tr>
                                <td class="py-3 pr-4 font-mono text-xs font-semibold text-emerald-700">{{ $apt->reference_code }}</td>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">{{ $apt->patient_name }}</div>
                                    <div class="text-xs text-slate-500">{{ $apt->patient_phone }}</div>
                                </td>
                                <td class="py-3 pr-4 text-slate-700">{{ $apt->service_name }}</td>
                                <td class="py-3 pr-4 text-slate-700">{{ $apt->scheduled_date?->format('Y-m-d') }} &middot; {{ $apt->scheduled_time }}</td>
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

    {{-- Future enhancement: Website Forms API & CRM Sync hidden until needed
    @if ($business && $canManage)
        @php
            $openAdvanced = $plainApiKey !== null || $errors->hasAny(['crmWebhookUrl', 'templateName', 'templateLanguage']);
        @endphp
        <section
            class="rounded-xl border border-slate-200 bg-white shadow-sm"
            x-data="{ showAdvanced: @js($openAdvanced), showCode: false, copiedUrl: false, stack: 'wp' }"
        >
            <button
                type="button"
                @click="showAdvanced = !showAdvanced"
                class="flex w-full items-center justify-between px-6 py-4 text-left hover:bg-slate-50"
            >
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Advanced: Website Forms &amp; CRM Sync (Optional)</h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Use this only if you want your website's contact forms to send leads into Team Inbox, or push bookings to your external CRM.
                    </p>
                </div>
                <span class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-700" x-text="showAdvanced ? 'Hide' : 'Open Settings'"></span>
            </button>

            <div x-show="showAdvanced" style="display: none;" class="space-y-6 border-t border-slate-200 p-6">
                <div class="grid gap-6 lg:grid-cols-2">
                    <!-- 1. Receive Website Contact Form Leads -->
                    <div class="flex flex-col justify-between space-y-4 rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-800">1. Receive Website Form Leads</p>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $keyPrefix ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $keyPrefix ? 'Key Active' : 'Not Connected' }}
                                </span>
                            </div>

                            <p class="text-xs leading-relaxed text-slate-600">
                                Connect any website contact form so new submissions appear in Team Inbox automatically.
                            </p>

                            <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs">
                                <span class="truncate font-mono text-slate-700">{{ $apiEndpoint }}</span>
                                <button
                                    type="button"
                                    @click="navigator.clipboard.writeText(@js($apiEndpoint)); copiedUrl = true; setTimeout(() => copiedUrl = false, 2000)"
                                    class="shrink-0 rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-700 hover:bg-slate-100"
                                >
                                    <span x-text="copiedUrl ? 'Copied' : 'Copy URL'"></span>
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" wire:click="generateWebsiteApiKey" class="rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                                    {{ $keyPrefix ? 'Regenerate API Key' : 'Generate API Key' }}
                                </button>
                                @if ($keyPrefix)
                                    <button type="button" wire:click="revokeWebsiteApiKey" class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                        Revoke Key
                                    </button>
                                    <code class="text-[11px] text-slate-500">{{ $keyPrefix }}...</code>
                                @endif
                            </div>
                        </div>

                        <form wire:submit="saveWebsiteSettings" class="space-y-3 border-t border-slate-200 pt-3">
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" wire:model="autoSendTemplate" class="rounded border-slate-300 text-emerald-600">
                                <span>Send an automatic WhatsApp welcome message when the visitor opts in</span>
                            </label>

                            @if ($autoSendTemplate)
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <input type="text" wire:model="templateName" placeholder="Meta template name (e.g. lead_welcome)" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs">
                                        @error('templateName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <input type="text" wire:model="templateLanguage" placeholder="en_US" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs">
                                        @error('templateLanguage') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            @endif

                            <button type="submit" class="rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-slate-800">
                                Save Form Settings
                            </button>
                        </form>
                    </div>

                    <!-- 2. Send Bookings & Leads to Your CRM -->
                    <div class="flex flex-col justify-between space-y-4 rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-800">2. Send Leads &amp; Bookings to Your CRM</p>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $crmIntegration ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $crmIntegration ? $crmIntegration->status->label() : 'Optional' }}
                                </span>
                            </div>

                            <p class="text-xs leading-relaxed text-slate-600">
                                Paste a webhook URL from your CRM, Zapier, Make, or custom website to receive live updates whenever a lead or booking happens.
                            </p>

                            <form wire:submit="saveCrmWebhook" class="flex flex-wrap gap-2">
                                <input
                                    type="url"
                                    wire:model="crmWebhookUrl"
                                    placeholder="https://your-crm-or-site.com/webhook"
                                    required
                                    class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                >
                                <button type="submit" class="rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-medium text-white hover:bg-slate-800">
                                    Save
                                </button>
                                @if ($crmIntegration)
                                    <button type="button" wire:click="testCrmWebhook" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        Send Test
                                    </button>
                                @endif
                            </form>
                            @error('crmWebhookUrl') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        @if ($crmIntegration && data_get($crmIntegration->credentials, 'signing_secret'))
                            <div class="border-t border-slate-200 pt-3 text-[11px] text-slate-500">
                                Signing secret: <code class="rounded bg-white px-1.5 py-0.5 text-slate-800">{{ substr((string) data_get($crmIntegration->credentials, 'signing_secret'), 0, 12) }}...</code>
                                @if (data_get($crmIntegration->settings, 'last_delivery_message'))
                                    &middot; Last delivery: <span class="font-medium {{ data_get($crmIntegration->settings, 'last_delivery_ok') ? 'text-emerald-700' : 'text-rose-700' }}">{{ data_get($crmIntegration->settings, 'last_delivery_message') }}</span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Collapsible Code Examples (Hidden unless requested by developer) -->
                <div class="border-t border-slate-200 pt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-xs font-semibold text-slate-800">Developer Setup Guide</p>
                            <p class="text-[11px] text-slate-500">Ready-to-paste examples if your developer is connecting custom forms or webhooks.</p>
                        </div>
                        <button
                            type="button"
                            @click="showCode = !showCode"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            x-text="showCode ? 'Hide Code Examples' : 'Show Code Examples'"
                        ></button>
                    </div>

                    <div x-show="showCode" style="display: none;" class="mt-4 space-y-3">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (['wp' => 'WordPress / Zapier', 'php' => 'PHP / CodeIgniter', 'js' => 'Node / JS Backend', 'webhook' => 'Verify Webhook'] as $key => $label)
                                <button
                                    type="button"
                                    @click="stack = '{{ $key }}'"
                                    :class="stack === '{{ $key }}' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                                    class="rounded-md px-2.5 py-1 text-[11px] font-medium"
                                >
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>

                        <div x-show="stack === 'wp'" class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs leading-relaxed text-slate-700">
                            In WPForms, Elementor, Shopify Flow, or Zapier, set your form webhook POST URL to <code class="rounded bg-white px-1">{{ $apiEndpoint }}</code>, add header <code class="rounded bg-white px-1">Authorization: Bearer YOUR_API_KEY</code>, and send fields <code class="rounded bg-white px-1">name</code>, <code class="rounded bg-white px-1">phone</code>, and <code class="rounded bg-white px-1">consent: true</code>.
                        </div>

                        <div x-show="stack === 'php'" style="display: none;">
                            <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-200">$ch = curl_init('{{ $apiEndpoint }}');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer YOUR_API_KEY'],
    CURLOPT_POSTFIELDS => json_encode(['name' => $name, 'phone' => $phone, 'service' => $service, 'consent' => true]),
]);
curl_exec($ch);</pre>
                        </div>

                        <div x-show="stack === 'js'" style="display: none;">
                            <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-200">await fetch('{{ $apiEndpoint }}', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${process.env.WAMP_API_KEY}` },
  body: JSON.stringify({ name, phone, service, consent: true })
});</pre>
                        </div>

                        <div x-show="stack === 'webhook'" style="display: none;">
                            <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-200">$payload = file_get_contents('php://input');
$valid = hash_equals('sha256=' . hash_hmac('sha256', $payload, $signingSecret), $_SERVER['HTTP_X_WAMP_SIGNATURE'] ?? '');</pre>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif
    --}}
</div>
