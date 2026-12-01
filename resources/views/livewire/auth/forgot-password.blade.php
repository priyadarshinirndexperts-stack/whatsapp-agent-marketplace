<div>
    <div>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-slate-900">Reset your password</h1>
        <p class="mt-1 text-sm text-slate-600">Enter your work email and we will send you a reset link.</p>
    </div>

    @if ($statusMessage)
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <form wire:submit="sendResetLink" class="mt-6 space-y-5">
        <div>
            <label for="reset-email" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Email address</label>
            <input
                id="reset-email"
                type="email"
                wire:model="email"
                placeholder="you@company.com"
                required
                autofocus
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20"
            >
            @error('email')
                <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <button
            type="submit"
            class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-50"
            wire:loading.attr="disabled"
        >
            Send Reset Link
        </button>
    </form>

    <div class="mt-7 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
        Remembered your password?
        <a href="{{ route('login') }}" wire:navigate class="font-semibold text-emerald-700 hover:underline">
            Back to sign in &rarr;
        </a>
    </div>
</div>
