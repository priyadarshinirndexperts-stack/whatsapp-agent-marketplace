<div>
    <div>
        <span
            class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
            5-Minute Setup
        </span>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-slate-900">Create your business workspace</h1>
        <p class="mt-1 text-sm text-slate-600">Launch your industry dashboard and connect WhatsApp in minutes.</p>
    </div>

    <form wire:submit="register" class="mt-6 space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="name" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Your
                    name</label>
                <input id="name" type="text" wire:model="name" placeholder="Dr. Riya Sharma" required autofocus
                    class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
                @error('name')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="email" class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Work
                    email</label>
                <input id="email" type="email" wire:model="email" placeholder="riya@clinic.com" required
                    class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
                @error('email')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div>
            <label for="businessName"
                class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Business name</label>
            <input id="businessName" type="text" wire:model="businessName" placeholder="e.g. Horizon Dental Clinic"
                required
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
            @error('businessName')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="industry"
                class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Industry</label>
            <select id="industry" wire:model="industry"
                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2 text-sm text-slate-900 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
                @foreach ($industries as $industryOption)
                    <option value="{{ $industryOption }}">{{ $industryOption }}</option>
                @endforeach
            </select>
            @error('industry')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="password"
                    class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Password</label>
                <input id="password" type="password" wire:model="password" placeholder="Min. 8 characters" required
                    class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
                @error('password')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation"
                    class="block text-xs font-semibold uppercase tracking-wide text-slate-700">Confirm password</label>
                <input id="password_confirmation" type="password" wire:model="password_confirmation"
                    placeholder="Enter your password" required
                    class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-slate-50/70 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20">
            </div>
        </div>

        <button type="submit"
            class="mt-2 w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2 disabled:opacity-50"
            wire:loading.attr="disabled">
            <span wire:loading.remove>Create workspace</span>
            <span wire:loading>Creating workspace...</span>
        </button>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-4 text-center text-sm text-slate-600">
        Already have a workspace?
        <a href="{{ route('login') }}" wire:navigate
            class="font-semibold text-emerald-700 hover:text-emerald-800 hover:underline">
            Sign in &rarr;
        </a>
    </div>
</div>