<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? config('app.name') }}</title>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <div class="grid min-h-screen lg:grid-cols-12">
        <!-- Left Brand & Value Panel -->
        <aside
            class="relative hidden flex-col justify-between overflow-hidden bg-slate-900 p-10 text-slate-100 lg:col-span-5 lg:flex xl:p-14">
            <div
                class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-emerald-500/15 blur-3xl">
            </div>
            <div
                class="pointer-events-none absolute -bottom-24 -left-24 h-72 w-72 rounded-full bg-emerald-600/10 blur-3xl">
            </div>

            <div class="relative">
                <a href="{{ url('/') }}" class="inline-flex items-center gap-3">
                    <span
                        class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-500 text-sm font-bold text-slate-950 shadow-sm">
                        WA
                    </span>
                    <div class="leading-tight">
                        <span class="block text-base font-semibold text-white">{{ config('app.name') }}</span>
                        <span class="block text-xs text-emerald-400">WhatsApp Business AI Platform</span>
                    </div>
                </a>

                <h2 class="mt-12 text-3xl font-semibold leading-tight tracking-tight text-white">
                    Intelligent WhatsApp automation built for your industry.
                </h2>
                <p class="mt-4 text-sm leading-relaxed text-slate-300">
                    Deploy specialized AI agents tailored to your business operations—without flowbuilders, prompt
                    engineering, or complex technical setup.
                </p>

                <div class="mt-8 space-y-4">
                    <div class="flex items-start gap-3.5 rounded-xl border border-slate-800 bg-slate-800/50 p-4">
                        <span
                            class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-500/20 text-xs font-bold text-emerald-400">1</span>
                        <div>
                            <p class="text-sm font-medium text-white">Purpose-Built Industry Agents</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-slate-400">Launch pre-configured AI assistants
                                designed for domain-specific workflows, lead qualification, and seamless human handover.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3.5 rounded-xl border border-slate-800 bg-slate-800/50 p-4">
                        <span
                            class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-500/20 text-xs font-bold text-emerald-400">2</span>
                        <div>
                            <p class="text-sm font-medium text-white">Verified Knowledge Governance</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-slate-400">Ground every response strictly in
                                owner-approved business data, policies, and service catalogs with full version control.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3.5 rounded-xl border border-slate-800 bg-slate-800/50 p-4">
                        <span
                            class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-500/20 text-xs font-bold text-emerald-400">3</span>
                        <div>
                            <p class="text-sm font-medium text-white">Universal Web &amp; System Integration</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-slate-400">Connect any website, lead form, or
                                external CRM in minutes through a unified widget, REST API, and signed webhooks.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="relative border-t border-slate-800 pt-5 text-xs text-slate-400">
                Multi-Tenant Architecture &middot; Policy &amp; Opt-Out Compliance &middot; Role-Based Team Control
            </div>
        </aside>

        <!-- Right Auth Card Column -->
        <main class="flex flex-col items-center justify-center px-4 py-10 sm:px-8 lg:col-span-7">
            <div class="mb-6 text-center lg:hidden">
                <a href="{{ url('/') }}"
                    class="inline-flex items-center gap-2.5 text-lg font-semibold tracking-tight text-slate-900">
                    <span
                        class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-600 text-sm font-bold text-white shadow-sm">WA</span>
                    <span>{{ config('app.name') }}</span>
                </a>
            </div>

            <div
                class="w-full max-w-md rounded-2xl border border-slate-200/90 bg-white p-7 shadow-lg shadow-slate-200/60 sm:p-9">
                {{ $slot }}
            </div>
        </main>
    </div>
</body>

</html>