<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Message Templates</h1>
            <p class="mt-1 text-sm text-slate-600">
                Manage Meta-verified WhatsApp templates, or create your own template and request Meta verification.
            </p>
        </div>

        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    wire:click="syncFromMeta"
                    wire:loading.attr="disabled"
                    wire:target="syncFromMeta"
                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="syncFromMeta">Sync from Meta</span>
                    <span wire:loading wire:target="syncFromMeta">Syncing...</span>
                </button>
                <button
                    type="button"
                    wire:click="startCreate"
                    class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700"
                >
                    + New Meta Template
                </button>
            </div>
        @endif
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

    @if ($showEditor && $canManage)
        <section class="rounded-xl border border-emerald-200 bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 pb-3">
                <h2 class="text-base font-semibold text-slate-900">
                    {{ $editingTemplateId ? 'Customize Meta Template' : 'Create Custom Meta Template' }}
                </h2>
                <button type="button" wire:click="cancelEditor" class="text-xs font-medium text-slate-500 hover:text-slate-800">
                    Cancel
                </button>
            </div>

            <form wire:submit="saveTemplate" class="mt-4 space-y-4">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="tplName" class="block text-xs font-medium text-slate-700">Template Name (Meta Slug)</label>
                        <input
                            id="tplName"
                            type="text"
                            wire:model="name"
                            placeholder="e.g. appointment_reminder"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                        <p class="mt-1 text-[11px] text-slate-400">Lowercase letters, numbers, and underscores only.</p>
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="tplMetaCategory" class="block text-xs font-medium text-slate-700">Meta Category</label>
                        <select
                            id="tplMetaCategory"
                            wire:model="metaCategory"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option value="UTILITY">Utility (Bookings, updates, reminders)</option>
                            <option value="MARKETING">Marketing (Offers, announcements)</option>
                            <option value="AUTHENTICATION">Authentication (OTP / codes)</option>
                        </select>
                        @error('metaCategory') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="tplLang" class="block text-xs font-medium text-slate-700">Language Code</label>
                        <input
                            id="tplLang"
                            type="text"
                            wire:model="language"
                            placeholder="en_US"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                        @error('language') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="tplBody" class="block text-xs font-medium text-slate-700">Message Text</label>
                    <textarea
                        id="tplBody"
                        wire:model="body"
                        rows="3"
                        placeholder="Hi {{1}}, your appointment is confirmed for {{2}} at {{3}}."
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    ></textarea>
                    <p class="mt-1 text-[11px] text-slate-400">Use @{{1}}, @{{2}} for dynamic customer/booking details. Avoid starting or ending with a variable.</p>
                    @error('body') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                        <input type="checkbox" wire:model="isActive" class="rounded border-slate-300 text-emerald-600">
                        <span>Active in Team Inbox 24h template picker</span>
                    </label>

                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="cancelEditor" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                            Cancel
                        </button>
                        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-medium text-slate-800 hover:bg-slate-50">
                            Save Draft
                        </button>
                        <button
                            type="button"
                            wire:click="saveAndSubmitToMeta"
                            wire:loading.attr="disabled"
                            wire:target="saveAndSubmitToMeta"
                            class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            Save &amp; Request Meta Verification
                        </button>
                    </div>
                </div>
            </form>
        </section>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-4 sm:flex-row sm:items-center">
            <div class="flex flex-wrap gap-2">
                @php
                    $tabs = [
                        'all' => 'All',
                        'approved' => 'Meta Verified',
                        'pending' => 'Pending Review',
                        'attention' => 'Draft / Needs Action',
                    ];
                @endphp
                @foreach ($tabs as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('statusFilter', '{{ $key }}')"
                        class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $statusFilter === $key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                    >
                        {{ $label }} ({{ $counts[$key] ?? 0 }})
                    </button>
                @endforeach
            </div>

            <input
                type="search"
                wire:model.live.debounce.250ms="search"
                placeholder="Search template name or message..."
                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm sm:w-72"
            >
        </div>

        @if ($templates->isEmpty())
            <div class="py-10 text-center">
                <p class="text-sm font-medium text-slate-700">No Meta templates match this filter.</p>
                <p class="mt-1 text-xs text-slate-500">Click "+ New Meta Template" to create one and request Meta verification, or "Sync from Meta".</p>
            </div>
        @else
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                @foreach ($templates as $tpl)
                    <div class="flex flex-col justify-between rounded-xl border p-4 {{ $tpl->is_active ? 'border-slate-200 bg-white' : 'border-slate-200 bg-slate-50 opacity-75' }}">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $tpl->meta_status?->badgeClasses() ?? 'bg-slate-100 text-slate-600' }}">
                                        {{ $tpl->meta_status?->label() ?? 'Not sent to Meta yet' }}
                                    </span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium uppercase text-slate-600">
                                        {{ $tpl->meta_category ?: 'UTILITY' }}
                                    </span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                        {{ $tpl->is_prebuilt ? 'Starter' : 'Custom' }}
                                    </span>
                                </div>

                                <span class="text-[11px] font-medium {{ $tpl->is_active ? 'text-emerald-700' : 'text-slate-500' }}">
                                    {{ $tpl->is_active ? 'Active' : 'Paused' }} &middot; {{ $tpl->language }}
                                </span>
                            </div>

                            <h3 class="mt-2.5 font-mono text-sm font-semibold text-slate-900">{{ $tpl->name }}</h3>
                            <p class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-slate-600">{{ $tpl->body }}</p>

                            @if ($tpl->meta_status_updated_at)
                                <p class="mt-2 text-[11px] text-slate-400">Meta status updated {{ $tpl->meta_status_updated_at->diffForHumans() }}</p>
                            @endif

                            @if ($tpl->meta_rejection_reason)
                                <p class="mt-2 rounded-md bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-800">{{ $tpl->meta_rejection_reason }}</p>
                            @endif
                        </div>

                        @if ($canManage)
                            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="startEdit({{ $tpl->id }})" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                        Customize
                                    </button>
                                    @if ($tpl->meta_status === null || $tpl->meta_status->canResubmit())
                                        <button type="button" wire:click="submitToMeta({{ $tpl->id }})" wire:loading.attr="disabled" wire:target="submitToMeta({{ $tpl->id }})" class="rounded-md bg-amber-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-amber-700 disabled:opacity-50">
                                            {{ $tpl->meta_template_id === null ? 'Request Meta Verification' : 'Resubmit to Meta' }}
                                        </button>
                                    @endif
                                    @if ($tpl->meta_template_id)
                                        <button type="button" wire:click="refreshMetaStatus({{ $tpl->id }})" class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">
                                            Check status
                                        </button>
                                    @endif
                                </div>

                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="toggleActive({{ $tpl->id }})" class="text-xs font-medium text-slate-600 hover:text-slate-900">
                                        {{ $tpl->is_active ? 'Pause' : 'Enable' }}
                                    </button>
                                    <button type="button" wire:click="deleteTemplate({{ $tpl->id }})" class="text-xs font-medium text-rose-600 hover:text-rose-800">
                                        Delete
                                    </button>
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
