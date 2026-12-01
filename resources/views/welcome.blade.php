<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'WhatsApp Agent Marketplace') }} — AI WhatsApp Assistants for Businesses</title>
    <meta name="description"
        content="Install industry-ready AI WhatsApp agents in minutes. Zero flowcharts—connect WhatsApp, approve your business knowledge, and automate enquiries and bookings with human oversight.">

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    {{-- Top Navigation --}}
    <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
            <a href="{{ url('/') }}" class="flex items-center gap-2.5">
                <span
                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-600 text-xs font-bold tracking-tight text-white shadow-sm">
                    WA
                </span>
                <div class="leading-tight">
                    <span class="block text-sm font-semibold text-slate-900">{{ config('app.name') }}</span>
                    <span class="block text-[11px] text-slate-500">Ready-to-run WhatsApp AI Agents</span>
                </div>
            </a>

            <nav class="hidden items-center gap-6 text-sm font-medium text-slate-600 md:flex">
                <a href="#agents" class="transition hover:text-slate-900">Industry Agents</a>
                <a href="#how-it-works" class="transition hover:text-slate-900">How It Works</a>
                <a href="#guardrails" class="transition hover:text-slate-900">Safety &amp; Inbox</a>
            </nav>

            <div class="flex items-center gap-3">
                @auth
                    <a href="{{ auth()->user()?->isSuperAdmin() ? route('admin.overview') : route('dashboard') }}"
                        class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-slate-800">
                        Open Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                        class="rounded-lg px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 hover:text-slate-900">
                        Log in
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}"
                            class="inline-flex items-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-emerald-700">
                            Create Workspace
                        </a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <main>
        {{-- Hero Section --}}
        <section class="relative overflow-hidden border-b border-slate-200 bg-white">
            <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 lg:grid-cols-12 lg:px-8 lg:py-22">
                <div class="lg:col-span-7">
                    <span
                        class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                        No Flowchart Builders &middot; Zero Prompt Engineering
                    </span>

                    <h1 class="mt-5 text-3xl font-bold tracking-tight text-slate-900 sm:text-5xl sm:leading-[1.12]">
                        Launch Purpose-Built AI WhatsApp Assistants in 5 Minutes.
                    </h1>

                    <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600 sm:text-lg">
                        Install a pre-built vertical AI agent for your business, approve your verified hours and prices
                        in the Knowledge Hub, and let it answer customers, capture enquiries, and coordinate bookings
                        24/7 — with instant human takeover in your Team Inbox.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-3.5">
                        @auth
                            <a href="{{ auth()->user()?->isSuperAdmin() ? route('admin.overview') : route('dashboard') }}"
                                class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                                Go to Workspace
                            </a>
                            <a href="{{ route('marketplace.index') }}"
                                class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                                Browse Marketplace
                            </a>
                        @else
                            @if (Route::has('register'))
                                <a href="{{ route('register') }}"
                                    class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                                    Start Your Workspace
                                </a>
                            @endif
                            <a href="{{ route('login') }}"
                                class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                                Sign in to Dashboard
                            </a>
                        @endauth
                    </div>

                    <div
                        class="mt-8 grid grid-cols-3 gap-4 border-t border-slate-100 pt-6 text-xs text-slate-600 sm:max-w-lg">
                        <div>
                            <p class="font-semibold text-slate-900">Approved Facts Only</p>
                            <p class="mt-0.5">Grounded in your Knowledge Hub</p>
                        </div>
                        <div>
                            <p class="font-semibold text-slate-900">Staff Approval Queue</p>
                            <p class="mt-0.5">Review bookings before confirmation</p>
                        </div>
                        <div>
                            <p class="font-semibold text-slate-900">Meta Guardrails</p>
                            <p class="mt-0.5">STOP opt-outs &amp; 24h window checks</p>
                        </div>
                    </div>
                </div>

                {{-- Live Product Preview Card --}}
                <div class="lg:col-span-5">
                    <div class="rounded-2xl border border-slate-200 bg-slate-900 p-5 text-slate-100 shadow-xl">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-3.5">
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-500/20 text-xs font-bold text-emerald-400">
                                    AI
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-white">Patient Care &amp; Scheduling Agent</p>
                                    <p class="text-[11px] text-emerald-400">WhatsApp Connected &middot; AI Handling</p>
                                </div>
                            </div>
                            <span
                                class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[11px] font-medium text-slate-300">
                                Live Preview
                            </span>
                        </div>

                        <div class="mt-4 space-y-3 text-xs leading-relaxed">
                            <div class="ml-8 rounded-xl rounded-tr-sm bg-slate-800 px-3.5 py-2.5 text-slate-200">
                                Hi, are you open Saturday morning and can I book a dental checkup for 10:00?
                            </div>

                            <div
                                class="mr-6 rounded-xl rounded-tl-sm border border-emerald-500/30 bg-emerald-950/60 px-3.5 py-2.5 text-emerald-50">
                                <p>
                                    Yes! We are open Mon&ndash;Sat, 9:00 AM &ndash; 6:00 PM. A 10:00 AM dental checkup
                                    slot is
                                    available tomorrow. May I confirm your full name?
                                </p>
                                <p class="mt-1.5 text-[10px] font-medium text-emerald-300">
                                    Source: Clinic Hours &amp; Pricing v2 (Approved)
                                </p>
                            </div>

                            <div class="ml-8 rounded-xl rounded-tr-sm bg-slate-800 px-3.5 py-2.5 text-slate-200">
                                Riya Sharma, please book 10:00 AM.
                            </div>

                            <div class="rounded-xl border border-amber-400/30 bg-amber-950/40 p-3">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-amber-200">Slot Logged: #APT-2041</span>
                                    <span
                                        class="rounded bg-amber-500/20 px-2 py-0.5 text-[10px] font-semibold text-amber-300">
                                        Pending Staff Approval
                                    </span>
                                </div>
                                <p class="mt-1 text-[11px] text-amber-100/80">
                                    Your team can Approve, Reject, or Take Over chat in 1 click from Team Inbox.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Industry Agents Catalogue Preview --}}
        <section id="agents" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Agent Marketplace</p>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                        One Flagship Agent Per Industry &mdash; Modular Skills Inside
                    </h2>
                    <p class="mt-2 max-w-2xl text-sm text-slate-600">
                        Instead of juggling multiple bots on one WhatsApp number, toggle the exact capabilities your
                        workspace needs in a single setup wizard.
                    </p>
                </div>
                @if (Route::has('register'))
                    <a href="{{ route('register') }}"
                        class="inline-flex w-fit items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-100">
                        Install in Workspace &rarr;
                    </a>
                @endif
            </div>

            <div class="mt-8 grid gap-6 md:grid-cols-2">
                {{-- Clinic Agent Card --}}
                <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">
                                Healthcare &amp; Clinics
                            </span>
                            <span class="text-xs font-medium text-slate-500">Clinical Coordination</span>
                        </div>
                        <h3 class="mt-4 text-xl font-semibold text-slate-900">Patient Care &amp; Scheduling Agent</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            Answers clinic timings, doctor fees, and insurance questions, captures patient enquiries,
                            checks real slot availability, and escalates urgent medical symptoms straight to staff.
                        </p>

                        <ul class="mt-5 grid gap-2 text-xs text-slate-700 sm:grid-cols-2">
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                                Clinic Info &amp; Approved FAQs
                            </li>
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                                Patient Enquiry Intake
                            </li>
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                                Verified Slot Booking
                            </li>
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                                Clinical Triage Handover
                            </li>
                        </ul>
                    </div>
                </div>

                {{-- Property Lead Agent Card --}}
                <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                                Real Estate
                            </span>
                            <span class="text-xs font-medium text-slate-500">Lead Qualification</span>
                        </div>
                        <h3 class="mt-4 text-xl font-semibold text-slate-900">Property Lead Agent</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            Engages buyer and tenant WhatsApp leads 24/7, qualifies budget, preferred locality, and
                            move-in timeline, shares matching approved listings, and routes hot leads to advisors.
                        </p>

                        <ul class="mt-5 grid gap-2 text-xs text-slate-700 sm:grid-cols-2">
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-slate-700"></span>
                                Budget &amp; Locality Capture
                            </li>
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-slate-700"></span>
                                Approved Listing Matching
                            </li>
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-slate-700"></span>
                                Site-Visit Coordination
                            </li>
                            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                <span class="h-1.5 w-1.5 rounded-full bg-slate-700"></span>
                                Advisor Handover Rules
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        {{-- 4-Step Non-Technical Workflow --}}
        <section id="how-it-works" class="border-y border-slate-200 bg-white">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Guided Onboarding</p>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                        From Sign-Up to Live WhatsApp Replies in Four Guided Steps
                    </h2>
                </div>

                <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <span
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-900 text-xs font-bold text-white">1</span>
                        <h3 class="mt-4 text-sm font-semibold text-slate-900">Connect WhatsApp</h3>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                            Link your verified WhatsApp Business line cleanly from Step 1 without managing webhooks.
                        </p>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <span
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-900 text-xs font-bold text-white">2</span>
                        <h3 class="mt-4 text-sm font-semibold text-slate-900">Approve Knowledge</h3>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                            Add services, hours, pricing, and policies with version history and conflict/stale audits.
                        </p>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <span
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-900 text-xs font-bold text-white">3</span>
                        <h3 class="mt-4 text-sm font-semibold text-slate-900">Set Skills &amp; Rules</h3>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                            Choose tone, languages, modular capabilities, and human escalation triggers with checkboxes.
                        </p>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-5">
                        <span
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-600 text-xs font-bold text-white">4</span>
                        <h3 class="mt-4 text-sm font-semibold text-slate-900">Go Live</h3>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                            Activate your agent and monitor conversations in the Team Inbox.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Safety, Compliance & Team Inbox --}}
        <section id="guardrails" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
            <div class="rounded-2xl bg-slate-900 p-8 text-white sm:p-10">
                <div class="grid gap-8 lg:grid-cols-12 lg:items-center">
                    <div class="lg:col-span-5">
                        <p class="text-xs font-semibold uppercase tracking-wider text-emerald-400">Built for Production
                            Trust</p>
                        <h2 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">
                            AI That Knows When to Answer &mdash; and When to Hand Over
                        </h2>
                        <p class="mt-3 text-sm leading-relaxed text-slate-300">
                            Businesses avoid AI chatbots because they invent answers or spam customers. Every
                            workspace runs behind strict safety, Meta policy, and role-based controls.
                        </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:col-span-7">
                        <div class="rounded-xl border border-slate-800 bg-slate-800/60 p-4">
                            <h3 class="text-sm font-semibold text-white">Confirmed-Outcome Guard</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-300">
                                Never claims a booking is confirmed unless the scheduler tool succeeds and staff
                                approval (when enabled) is completed.
                            </p>
                        </div>

                        <div class="rounded-xl border border-slate-800 bg-slate-800/60 p-4">
                            <h3 class="text-sm font-semibold text-white">Meta Policy Compliance</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-300">
                                Automatic <code class="text-emerald-300">STOP</code>/<code
                                    class="text-emerald-300">START</code>
                                opt-out tracking, 24-hour reply window enforcement, and per-contact flood limits.
                            </p>
                        </div>

                        <div class="rounded-xl border border-slate-800 bg-slate-800/60 p-4">
                            <h3 class="text-sm font-semibold text-white">1-Click Team Inbox Takeover</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-300">
                                Staff can pause AI, add private internal notes, tag conversations, and approve pending
                                actions from one unified inbox.
                            </p>
                        </div>

                        <div class="rounded-xl border border-slate-800 bg-slate-800/60 p-4">
                            <h3 class="text-sm font-semibold text-white">Role-Based Workspaces</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-300">
                                Separate permissions for Workspace Owners, Admins, Inbox Operators, and Read-Only
                                Viewers across every team.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- Footer --}}
    <footer class="border-t border-slate-200 bg-white py-8">
        <div
            class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-4 text-xs text-slate-500 sm:flex-row sm:px-6 lg:px-8">
            <p>&copy; {{ now()->year }} {{ config('app.name') }}. Built for multi-tenant WhatsApp AI operations.</p>
            <div class="flex items-center gap-5">
                @auth
                    <a href="{{ route('dashboard') }}" class="hover:text-slate-900">Dashboard</a>
                    <a href="{{ route('marketplace.index') }}" class="hover:text-slate-900">Marketplace</a>
                @else
                    <a href="{{ route('login') }}" class="hover:text-slate-900">Log in</a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="hover:text-slate-900">Register</a>
                    @endif
                @endauth
            </div>
        </div>
    </footer>
</body>

</html>