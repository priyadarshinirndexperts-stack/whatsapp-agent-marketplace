<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Team &amp; Roles</h1>
        <p class="mt-1 text-sm text-slate-600">
            Invite staff members to {{ $business->name }} and control who can manage setup, handle Team Inbox chats, or view read-only reports.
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

    @if ($temporaryPassword)
        <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-4">
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-900">Share New Staff Login Details</p>
            <p class="mt-1 text-xs text-emerald-800">
                Email: <code class="rounded bg-white px-1.5 py-0.5 text-slate-900">{{ $invitedEmail }}</code>
                &middot; Temporary Password: <code class="rounded bg-slate-900 px-2 py-0.5 font-mono text-emerald-300">{{ $temporaryPassword }}</code>
            </p>
            <p class="mt-1 text-[11px] text-emerald-700">
                The member will be asked to set a new password on their first login.
            </p>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Add Staff Form --}}
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-1">
            <h2 class="text-base font-semibold text-slate-900">Add Team Member</h2>
            <p class="mt-1 text-xs text-slate-600">
                Existing platform users join immediately; new emails get a one-time temporary password.
            </p>

            <form wire:submit="inviteMember" class="mt-4 space-y-4">
                <div>
                    <label for="inviteName" class="block text-xs font-medium text-slate-700">Full Name</label>
                    <input id="inviteName" type="text" wire:model="inviteName" placeholder="e.g. Ananya Rao" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error('inviteName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="inviteEmail" class="block text-xs font-medium text-slate-700">Work Email</label>
                    <input id="inviteEmail" type="email" wire:model="inviteEmail" placeholder="staff@clinic.com" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error('inviteEmail') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="inviteRole" class="block text-xs font-medium text-slate-700">Workspace Role</label>
                    <select id="inviteRole" wire:model="inviteRole" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        @foreach ($assignableRoles as $roleValue)
                            @php $roleEnum = \App\Enums\BusinessRole::from($roleValue); @endphp
                            <option value="{{ $roleValue }}">{{ $roleEnum->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[11px] text-slate-500">
                        Operators handle Team Inbox &amp; bookings. Viewers have read-only access. Admins can manage setup.
                    </p>
                    @error('inviteRole') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="invitePassword" class="block text-xs font-medium text-slate-700">Temporary Password (optional)</label>
                    <input id="invitePassword" type="text" wire:model="invitePassword" autocomplete="new-password" placeholder="Leave blank to auto-generate" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <p class="mt-1 text-[11px] text-slate-500">
                        Used for new accounts only. The member will be required to change it on first login.
                    </p>
                    @error('invitePassword') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <button type="submit" class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                    Add to Workspace
                </button>
            </form>
        </section>

        {{-- Member Directory --}}
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900">Workspace Members ({{ $members->count() }})</h2>

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Member</th>
                            <th class="pb-3 pr-4">Role</th>
                            <th class="pb-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($members as $member)
                            @php
                                $memberRole = \App\Enums\BusinessRole::tryFrom((string) $member->pivot->role);
                                $isSelf = $member->id === $actor->id;
                                $canModifyRow = ! ($memberRole === \App\Enums\BusinessRole::Owner && $actorRole !== \App\Enums\BusinessRole::Owner);
                            @endphp
                            <tr>
                                <td class="py-3 pr-4">
                                    <div class="font-medium text-slate-900">
                                        {{ $member->name }}
                                        @if ($isSelf)
                                            <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600">You</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-slate-500">{{ $member->email }}</div>
                                </td>
                                <td class="py-3 pr-4">
                                    @if ($canModifyRow)
                                        <select
                                            wire:change="updateRole({{ $member->id }}, $event.target.value)"
                                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs"
                                        >
                                            @foreach ($assignableRoles as $roleValue)
                                                @php $optionRole = \App\Enums\BusinessRole::from($roleValue); @endphp
                                                <option value="{{ $roleValue }}" @selected($memberRole?->value === $roleValue)>
                                                    {{ $optionRole->label() }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">
                                            {{ $memberRole?->label() ?? 'Member' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 text-right">
                                    @if (! $isSelf && $canModifyRow)
                                        <button
                                            type="button"
                                            wire:click="removeMember({{ $member->id }})"
                                            class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50"
                                        >
                                            Remove
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Workspace Role Access Settings --}}
    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Role Access Settings</h2>
                <p class="mt-1 text-xs text-slate-600">
                    Control what each role can view and manage inside {{ $business->name }}.
                    @if (! $canEditRoleAccess)
                        <span class="font-medium text-slate-700">Only a workspace Owner can change these settings.</span>
                    @endif
                </p>
            </div>

            @if ($canEditRoleAccess && $hasCustomRoleAccess)
                <button
                    type="button"
                    wire:click="resetRoleAccess"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                >
                    Reset to Default Permissions
                </button>
            @endif
        </div>

        <form wire:submit="saveRoleAccess" class="mt-5 space-y-5">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Area / Permission</th>
                            <th class="pb-3 px-4 text-center">Owner</th>
                            @foreach ($configurableRoles as $cfgRole)
                                <th class="pb-3 px-4 text-center">{{ $cfgRole->label() }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($permissionsCatalog as $permKey => $permMeta)
                            <tr>
                                <td class="py-3 pr-4">
                                    <p class="font-medium text-slate-900">{{ $permMeta['label'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $permMeta['description'] }}</p>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-medium text-emerald-800">
                                        Always On
                                    </span>
                                </td>
                                @foreach ($configurableRoles as $cfgRole)
                                    <td class="py-3 px-4 text-center">
                                        <input
                                            type="checkbox"
                                            aria-label="{{ $cfgRole->label() }} {{ $permMeta['label'] }}"
                                            wire:model="roleMatrix.{{ $cfgRole->value }}.{{ $permKey }}"
                                            @disabled(! $canEditRoleAccess)
                                            class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-50"
                                        >
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($canEditRoleAccess)
                <div class="flex justify-end">
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700">
                        Save Role Access
                    </button>
                </div>
            @endif
        </form>
    </section>
</div>
