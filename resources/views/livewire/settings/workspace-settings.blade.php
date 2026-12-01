<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Workspace Settings</h1>
        <p class="mt-1 text-sm text-slate-600">
            Manage your business identity, industry profile, and workspace timezone.
        </p>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($business && $canManage)
        <section class="max-w-2xl rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Business Details</h2>
            <p class="mt-1 text-xs text-slate-500">
                Your AI agents use these workspace details alongside your approved Knowledge Hub.
            </p>

            <form wire:submit="saveWorkspace" class="mt-5 space-y-4">
                <div>
                    <label for="ws-name" class="block text-xs font-medium text-slate-700">Business Name</label>
                    <input id="ws-name" type="text" wire:model="businessName" required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error('businessName')
                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="ws-industry" class="block text-xs font-medium text-slate-700">Industry</label>
                        <select id="ws-industry" wire:model="industry"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            @foreach ($industries as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                        @error('industry')
                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="ws-timezone" class="block text-xs font-medium text-slate-700">Timezone</label>
                        <select id="ws-timezone" wire:model="timezone"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            @foreach ($timezones as $tz)
                                <option value="{{ $tz }}">{{ $tz }}</option>
                            @endforeach
                        </select>
                        @error('timezone')
                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <button type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                    Save Workspace Settings
                </button>
            </form>
        </section>
    @else
        <div class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600 shadow-sm">
            Workspace details are managed by your workspace Owner or Admin. You can edit your personal details on
            <a href="{{ route('profile.index') }}" wire:navigate class="font-medium text-emerald-700 hover:underline">My
                Profile</a>.
        </div>
    @endif
</div>