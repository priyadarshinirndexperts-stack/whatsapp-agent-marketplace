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

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased" x-data="{ sidebarOpen: false }">
    @php
        $user = auth()->user();
        $business = $user?->currentBusiness();
        $role = ($user && $business) ? $user->roleFor($business) : null;
        $isSuperAdmin = $user?->isSuperAdmin() ?? false;
        $canManageSetup = ($user && $business) ? $user->canManageAgentsFor($business) : false;
        $canManageWhatsApp = ($user && $business) ? $user->canManageWhatsAppFor($business) : false;
        $canManageTeam = ($user && $business) ? $user->canManageTeamFor($business) : false;
        $canViewAnalytics = ($user && $business) ? $user->canViewAnalyticsFor($business) : false;
        $profile = \App\Services\IndustryDashboardProfile::forIndustry($business?->industry);

        $openAlertsCount = $business?->knowledgeAlerts()->whereNull('resolved_at')->count() ?? 0;
        $pendingApprovalsCount = $business?->actionApprovals()
            ->where('status', \App\Domains\Inbox\Enums\ApprovalStatus::Pending->value)
            ->count() ?? 0;
        $hasConnectedWhatsApp = $business?->whatsappAccounts()
            ->where('status', \App\Domains\WhatsApp\Enums\WhatsAppAccountStatus::Connected)
            ->exists() ?? false;
    @endphp

    <div class="flex min-h-screen">
        <!-- Mobile backdrop -->
        <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"
            class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" style="display: none;"></div>

        <!-- Sidebar -->
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 flex-col border-r border-slate-200 bg-slate-900 text-slate-100 transition-transform duration-200 ease-in-out lg:static lg:translate-x-0">
            <!-- Brand -->
            <div class="flex h-16 items-center justify-between border-b border-slate-800 px-5">
                <a href="{{ $isSuperAdmin ? route('admin.overview') : route('dashboard') }}" wire:navigate
                    class="flex items-center gap-2.5">
                    <span
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-500 text-xs font-bold text-slate-950">
                        WA
                    </span>
                    <div class="leading-tight">
                        <span class="block text-sm font-semibold text-white">Agent Marketplace</span>
                        <span class="block text-[11px] text-slate-400">WhatsApp AI SaaS</span>
                    </div>
                </a>

                <button type="button" @click="sidebarOpen = false"
                    class="rounded-md p-1 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden"
                    aria-label="Close sidebar">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Active Workspace -->
            @if ($business)
                <div class="border-b border-slate-800 px-4 py-3">
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Active Workspace</p>
                    @php
                        $userWorkspaces = $user?->businesses()->orderBy('businesses.id')->get() ?? collect();
                    @endphp
                    @if ($userWorkspaces->count() > 1)
                        <form method="POST" action="{{ route('workspace.switch') }}" class="mt-1">
                            @csrf
                            <select
                                name="business_id"
                                onchange="this.form.submit()"
                                aria-label="Switch workspace"
                                class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-1 text-xs font-medium text-white focus:border-emerald-500 focus:outline-none"
                            >
                                @foreach ($userWorkspaces as $ws)
                                    <option value="{{ $ws->id }}" @selected($ws->id === $business->id)>
                                        {{ $ws->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @else
                        <p class="mt-0.5 truncate text-sm font-medium text-white">{{ $business->name }}</p>
                    @endif
                    <p class="mt-0.5 truncate text-xs text-slate-400">{{ $business->industry ?? 'Business' }}</p>
                </div>
            @elseif ($isSuperAdmin)
                <div class="border-b border-slate-800 px-4 py-3">
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-400">Platform Mode</p>
                    <p class="mt-0.5 text-sm font-medium text-white">Super Admin</p>
                </div>
            @endif

            <!-- Navigation -->
            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
                @if ($isSuperAdmin)
                    <div>
                        <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-emerald-400">Platform Admin
                        </p>
                        <div class="mt-2 space-y-1">
                            <a href="{{ route('admin.overview') }}" wire:navigate @click="sidebarOpen = false"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('admin.overview') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                                <span>Client Accounts</span>
                            </a>

                            <a href="{{ route('admin.products') }}" wire:navigate @click="sidebarOpen = false"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('admin.products') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                <span>Products &amp; Installs</span>
                            </a>

                            <a href="{{ route('admin.users') }}" wire:navigate @click="sidebarOpen = false"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('admin.users') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span>Users &amp; Products</span>
                            </a>

                            <a href="{{ route('admin.whatsapp') }}" wire:navigate @click="sidebarOpen = false"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('admin.whatsapp') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                                <span>WhatsApp Lines</span>
                            </a>
                        </div>
                    </div>
                @endif

                @if ($business)
                    <div>
                        <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Daily Operations
                        </p>
                        <div class="mt-2 space-y-1">
                            <a href="{{ route('dashboard') }}" wire:navigate @click="sidebarOpen = false"
                                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                                </svg>
                                <span>Dashboard</span>
                            </a>

                            <a href="{{ route('inbox.index') }}" wire:navigate @click="sidebarOpen = false"
                                class="flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('inbox.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                <span class="flex items-center gap-3">
                                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                                    </svg>
                                    <span>Team Inbox</span>
                                </span>

                                @if ($pendingApprovalsCount > 0)
                                    <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-bold text-slate-950">
                                        {{ $pendingApprovalsCount }}
                                    </span>
                                @endif
                            </a>

                            @if ($canViewAnalytics)
                                <a href="{{ route('analytics.index') }}" wire:navigate @click="sidebarOpen = false"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('analytics.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                    <span>Outcomes Analytics</span>
                                </a>
                            @endif

                        </div>
                    </div>

                    @if ($canManageSetup || $canManageWhatsApp || $canManageTeam)
                        <div>
                            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Setup &amp;
                                Marketplace</p>
                            <div class="mt-2 space-y-1">
                                @if ($canManageSetup)
                                    <a href="{{ route('marketplace.index') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('marketplace.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                                        </svg>
                                        <span>Agent Marketplace</span>
                                    </a>

                                    <a href="{{ route('agents.index') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('agents.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                        </svg>
                                        <span>My Agents</span>
                                    </a>

                                    <a href="{{ route('knowledge.index') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('knowledge.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span class="flex items-center gap-3">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                            </svg>
                                            <span>{{ $profile['knowledge_card_title'] }}</span>
                                        </span>

                                        @if ($openAlertsCount > 0)
                                            <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-bold text-slate-950">
                                                {{ $openAlertsCount }}
                                            </span>
                                        @endif
                                    </a>

                                    <a href="{{ route('templates.index') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('templates.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M7 8h10M7 12h6m-6 4h10M5 4h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z" />
                                        </svg>
                                        <span>Message Templates</span>
                                    </a>
                                @endif

                                @if ($canManageWhatsApp)
                                    <a href="{{ route('whatsapp.accounts') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('whatsapp.accounts') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <span class="flex items-center gap-3">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                            </svg>
                                            <span>WhatsApp Channel</span>
                                        </span>

                                        <span
                                            class="h-2 w-2 rounded-full {{ $hasConnectedWhatsApp ? 'bg-emerald-400' : 'bg-amber-400' }}"></span>
                                    </a>
                                @endif

                                @if ($canManageSetup)
                                    <a href="{{ route('integrations.index') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('integrations.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                                        </svg>
                                        <span>Website Widget</span>
                                    </a>
                                @endif

                                @if ($canManageTeam)
                                    <a href="{{ route('team.index') }}" wire:navigate @click="sidebarOpen = false"
                                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('team.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        <span>Team &amp; Roles</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif
                @endif

                <div>
                    <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Account</p>
                    <div class="mt-2 space-y-1">
                        <a href="{{ route('profile.index') }}" wire:navigate @click="sidebarOpen = false"
                            class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('profile.*') || request()->routeIs('settings.*') ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span>My Profile &amp; Workspace</span>
                        </a>
                    </div>
                </div>
            </nav>

            <!-- User Footer -->
            <div class="border-t border-slate-800 p-4">
                <div class="flex items-center justify-between gap-2">
                    <a href="{{ route('profile.index') }}" wire:navigate @click="sidebarOpen = false" class="min-w-0 hover:opacity-85">
                        <p class="truncate text-sm font-medium text-white">{{ $user?->name }}</p>
                        <p class="truncate text-xs text-slate-400">
                            {{ $isSuperAdmin ? 'Platform Admin' : ($role?->label() ?? 'Member') }}
                        </p>
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                            class="rounded-md border border-slate-700 px-2.5 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 hover:text-white">
                            Log out
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <!-- Main Content Column -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <button type="button" @click="sidebarOpen = true"
                        class="rounded-md p-2 text-slate-600 hover:bg-slate-100 hover:text-slate-900 lg:hidden"
                        aria-label="Open sidebar">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <h2 class="text-sm font-semibold text-slate-800 sm:text-base">
                        {{ $title ?? 'Workspace' }}
                    </h2>
                </div>

                <div class="flex items-center gap-3">
                    @if ($business)
                        <span
                            class="hidden items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium sm:inline-flex {{ $hasConnectedWhatsApp ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                            <span
                                class="h-1.5 w-1.5 rounded-full {{ $hasConnectedWhatsApp ? 'bg-emerald-600' : 'bg-amber-500' }}"></span>
                            {{ $hasConnectedWhatsApp ? 'WhatsApp Connected' : 'WhatsApp Not Connected' }}
                        </span>
                    @endif

                    @if ($canManageSetup)
                        <a href="{{ route('marketplace.index') }}" wire:navigate
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                            + Install Agent
                        </a>
                    @endif

                    <livewire:layout.notification-bell />
                </div>
            </header>

            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-6xl">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>
</body>

</html>