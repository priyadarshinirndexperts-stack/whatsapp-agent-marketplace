<div>
    <div>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-slate-900">Choose a new password</h1>
        <p class="mt-1 text-sm text-slate-600">Set a new password for your workspace account.</p>
    </div>

    <form wire:submit="resetPassword" class="mt-6 space-y-4">
        <div>
            <label for="rp-email" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Email address</label>
            <input
                id="rp-email"
                type="email"
                wire:model="email"
                required
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-sm text-slate-900 focus:border-emerald-600 focus:bg-white focus:outline-none"
            >
            @error('email') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="rp-password" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">New password</label>
            <input
                id="rp-password"
                type="password"
                wire:model="password"
                required
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-sm text-slate-900 focus:border-emerald-600 focus:bg-white focus:outline-none"
            >
            @error('password') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="rp-confirm" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Confirm password</label>
            <input
                id="rp-confirm"
                type="password"
                wire:model="password_confirmation"
                required
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-sm text-slate-900 focus:border-emerald-600 focus:bg-white focus:outline-none"
            >
        </div>

        <button type="submit" class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">
            Update Password
        </button>
    </form>
</div>
