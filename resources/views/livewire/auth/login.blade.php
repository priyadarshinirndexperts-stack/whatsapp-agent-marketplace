<div>
    <div>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-slate-900">Sign in to your workspace</h1>
        <p class="mt-1 text-sm text-slate-600">Manage your WhatsApp connections, AI assistants, and bookings.</p>
    </div>

    @if (session('status'))
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="authenticate" class="mt-7 space-y-5">
        <div>
            <label for="email" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Email
                address</label>
            <input id="email" type="email" wire:model="email" placeholder="you@company.com" required autofocus
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
            @error('email')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password"
                class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Password</label>
            <input id="password" type="password" wire:model="password" placeholder="Enter your password" required
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
            @error('password')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between gap-2">
            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" wire:model="remember"
                    class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600">
                <span>Keep me signed in</span>
            </label>

            <a href="{{ route('password.request') }}" wire:navigate class="text-xs font-medium text-emerald-700 hover:underline">
                Forgot password?
            </a>
        </div>

        <button type="submit"
            class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2 disabled:opacity-50"
            wire:loading.attr="disabled">
            <span wire:loading.remove>Sign in to Dashboard</span>
            <span wire:loading>Signing in...</span>
        </button>
    </form>

    <div class="mt-7 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
        New business?
        <a href="{{ route('register') }}" wire:navigate
            class="font-semibold text-emerald-700 hover:text-emerald-800 hover:underline">
            Create workspace &rarr;
        </a>
    </div>
</div>