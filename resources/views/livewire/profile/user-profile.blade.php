<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">My Profile &amp; Workspace</h1>
        <p class="mt-1 text-sm text-slate-600">
            View and edit your personal account details, workspace info, and password.
        </p>
    </div>

    @if ($mustChangePassword ?? false)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-semibold">Password update required</p>
            <p class="mt-0.5 text-xs text-amber-800">
                You signed in with a temporary password. Please set a new password below before accessing the rest of your workspace.
            </p>
        </div>
    @endif

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Read-only Account Summary -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-11 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">
                    {{ strtoupper(substr((string) ($user?->name ?? 'U'), 0, 2)) }}
                </span>
                <div class="min-w-0">
                    <p class="truncate text-base font-semibold text-slate-900">{{ $user?->name }}</p>
                    <p class="truncate text-xs text-slate-500">{{ $user?->email }}</p>
                </div>
            </div>

            <div class="space-y-2 border-t border-slate-100 pt-4 text-xs text-slate-600">
                <div class="flex justify-between gap-2">
                    <span class="text-slate-500">Account Type</span>
                    <span class="font-medium text-slate-900">
                        {{ $user?->isSuperAdmin() ? 'Platform Super Admin' : ($role?->label() ?? 'Member') }}
                    </span>
                </div>
                @if ($activeBusiness)
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Active Workspace</span>
                        <span class="font-medium text-slate-900">{{ $activeBusiness->name }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Industry</span>
                        <span class="font-medium text-slate-900">{{ $activeBusiness->industry ?? 'Business' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-500">Timezone</span>
                        <span class="font-medium text-slate-900">{{ $activeBusiness->timezone ?? 'UTC' }}</span>
                    </div>
                @endif
                <div class="flex justify-between gap-2">
                    <span class="text-slate-500">Member Since</span>
                    <span class="font-medium text-slate-900">{{ $user?->created_at?->format('M d, Y') }}</span>
                </div>
            </div>

            @if ($workspaces->isNotEmpty())
                <div class="border-t border-slate-100 pt-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Your Workspaces</p>
                    <ul class="mt-2 space-y-1.5 text-xs">
                        @foreach ($workspaces as $ws)
                            <li class="flex items-center justify-between rounded-lg bg-slate-50 px-2.5 py-1.5">
                                <span class="font-medium text-slate-800">{{ $ws->name }}</span>
                                <span class="text-[11px] text-slate-500">{{ \App\Enums\BusinessRole::tryFrom((string) $ws->pivot?->role)?->label() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        <!-- Edit Personal Details + Workspace + Password -->
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Personal Details</h2>

                <form wire:submit="saveProfile" class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="profile-name" class="block text-xs font-medium text-slate-700">Full Name</label>
                        <input id="profile-name" type="text" wire:model="name" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="profile-email" class="block text-xs font-medium text-slate-700">Email Address</label>
                        <input id="profile-email" type="email" wire:model="email" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                            Save Profile
                        </button>
                    </div>
                </form>
            </section>

            @if ($activeBusiness && $canManageWorkspace)
                <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Workspace Details</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Controls your business identity, industry dashboard, and local booking timezone.</p>

                    <form wire:submit="saveWorkspace" class="mt-4 space-y-4">
                        <div>
                            <label for="ws-name" class="block text-xs font-medium text-slate-700">Business Name</label>
                            <input id="ws-name" type="text" wire:model="businessName" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('businessName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="ws-industry" class="block text-xs font-medium text-slate-700">Industry</label>
                                <select id="ws-industry" wire:model="industry" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    @foreach ($industries as $option)
                                        <option value="{{ $option }}">{{ $option }}</option>
                                    @endforeach
                                </select>
                                @error('industry') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="ws-timezone" class="block text-xs font-medium text-slate-700">Timezone</label>
                                <select id="ws-timezone" wire:model="timezone" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                    @foreach ($timezones as $tz)
                                        <option value="{{ $tz }}">{{ $tz }}</option>
                                    @endforeach
                                </select>
                                @error('timezone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                            Save Workspace Details
                        </button>
                    </form>
                </section>
            @endif

            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Set New Password</h2>

                <form wire:submit="changePassword" class="mt-4 space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="pw-new" class="block text-xs font-medium text-slate-700">New Password</label>
                            <input id="pw-new" type="password" wire:model="newPassword" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('newPassword') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="pw-confirm" class="block text-xs font-medium text-slate-700">Confirm New Password</label>
                            <input id="pw-confirm" type="password" wire:model="newPassword_confirmation" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>

                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700">
                        Update Password
                    </button>
                </form>
            </section>
        </div>
    </div>
</div>
