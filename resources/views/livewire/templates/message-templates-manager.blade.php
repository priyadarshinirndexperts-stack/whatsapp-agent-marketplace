<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Message Templates</h1>
            <p class="mt-1 text-sm text-slate-600">
                Customize prebuilt quick replies, 24-hour Meta WhatsApp templates, and website greetings for your team.
            </p>
        </div>

        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2">
                <select
                    wire:model="importIndustry"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700"
                    aria-label="Starter pack industry"
                >
                    @foreach ($industries as $industryOption)
                        <option value="{{ $industryOption }}">{{ $industryOption }}</option>
                    @endforeach
                </select>
                <button
                    type="button"
                    wire:click="importStarterPack"
                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                >
                    Load Starter Pack
                </button>
                <button
                    type="button"
                    wire:click="startCreate"
                    class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700"
                >
                    + New Template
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
                    {{ $editingTemplateId ? 'Customize Template' : 'Create New Template' }}
                </h2>
                <button type="button" wire:click="cancelEditor" class="text-xs font-medium text-slate-500 hover:text-slate-800">
                    Cancel
                </button>
            </div>

            <form wire:submit="saveTemplate" class="mt-4 space-y-4">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="tplName" class="block text-xs font-medium text-slate-700">Template Name / Meta Slug</label>
                        <input
                            id="tplName"
                            type="text"
                            wire:model="name"
                            placeholder="e.g. Appointment Confirmed or appointment_reminder"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                        @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="tplCategory" class="block text-xs font-medium text-slate-700">Usage Category</label>
                        <select
                            id="tplCategory"
                            wire:model="category"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                            @endforeach
                        </select>
                        @error('category') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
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
                        placeholder="Write your template copy. For 24h Meta templates, you can use @{{1}} for customer name."
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    ></textarea>
                    @error('body') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                        <input type="checkbox" wire:model="isActive" class="rounded border-slate-300 text-emerald-600">
                        <span>Active in Team Inbox &amp; workspace dropdowns</span>
                    </label>

                    <div class="flex gap-2">
                        <button type="button" wire:click="cancelEditor" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                            Cancel
                        </button>
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800">
                            {{ $editingTemplateId ? 'Save Changes' : 'Create Template' }}
                        </button>
                    </div>
                </div>
            </form>
        </section>
    @endif

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-4 sm:flex-row sm:items-center">
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    wire:click="$set('categoryFilter', 'all')"
                    class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $categoryFilter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    All ({{ $counts['all'] }})
                </button>
                @foreach ($categories as $cat)
                    <button
                        type="button"
                        wire:click="$set('categoryFilter', '{{ $cat->value }}')"
                        class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $categoryFilter === $cat->value ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                    >
                        {{ $cat->label() }} ({{ $counts[$cat->value] ?? 0 }})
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
                <p class="text-sm font-medium text-slate-700">No message templates match this filter.</p>
                <p class="mt-1 text-xs text-slate-500">Use "Load Starter Pack" or "+ New Template" above to populate your library.</p>
            </div>
        @else
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                @foreach ($templates as $tpl)
                    @php
                        $catBadge = match ($tpl->category) {
                            \App\Domains\Inbox\Enums\MessageTemplateCategory::WhatsAppTemplate => 'bg-amber-100 text-amber-800',
                            \App\Domains\Inbox\Enums\MessageTemplateCategory::WidgetGreeting => 'bg-sky-100 text-sky-800',
                            default => 'bg-emerald-100 text-emerald-800',
                        };
                    @endphp
                    <div class="flex flex-col justify-between rounded-xl border p-4 {{ $tpl->is_active ? 'border-slate-200 bg-white' : 'border-slate-200 bg-slate-50 opacity-75' }}">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $catBadge }}">
                                        {{ $tpl->category->label() }}
                                    </span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                        {{ $tpl->is_prebuilt ? 'Prebuilt' : 'Custom' }}
                                    </span>
                                    @if ($tpl->industry)
                                        <span class="text-[11px] text-slate-400">&middot; {{ $tpl->industry }}</span>
                                    @endif
                                </div>

                                <span class="text-[11px] font-medium {{ $tpl->is_active ? 'text-emerald-700' : 'text-slate-500' }}">
                                    {{ $tpl->is_active ? 'Active' : 'Paused' }} &middot; {{ $tpl->language }}
                                </span>
                            </div>

                            <h3 class="mt-2.5 text-sm font-semibold text-slate-900">{{ $tpl->name }}</h3>
                            <p class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-slate-600">{{ $tpl->body }}</p>

                            @if ($tpl->requiresMetaApproval())
                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-medium {{ $tpl->meta_status?->badgeClasses() ?? 'bg-slate-100 text-slate-600' }}">
                                        {{ $tpl->meta_status?->label() ?? 'Not sent to Meta yet' }}
                                    </span>
                                    @if ($tpl->meta_status_updated_at)
                                        <span class="text-[11px] text-slate-400">{{ $tpl->meta_status_updated_at->diffForHumans() }}</span>
                                    @endif
                                </div>
                                @if ($tpl->meta_rejection_reason)
                                    <p class="mt-1.5 rounded-md bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-800">{{ $tpl->meta_rejection_reason }}</p>
                                @endif
                            @endif
                        </div>

                        @if ($canManage)
                            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="startEdit({{ $tpl->id }})" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                        Customize
                                    </button>
                                    <button type="button" wire:click="duplicateTemplate({{ $tpl->id }})" class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">
                                        Duplicate
                                    </button>
                                    @if ($tpl->requiresMetaApproval())
                                        @if ($tpl->meta_status === null || $tpl->meta_status->canResubmit())
                                            <button type="button" wire:click="submitToMeta({{ $tpl->id }})" wire:loading.attr="disabled" wire:target="submitToMeta({{ $tpl->id }})" class="rounded-md bg-amber-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-amber-700 disabled:opacity-50">
                                                {{ $tpl->meta_template_id === null ? 'Send to Meta' : 'Resubmit to Meta' }}
                                            </button>
                                        @endif
                                        @if ($tpl->meta_template_id)
                                            <button type="button" wire:click="refreshMetaStatus({{ $tpl->id }})" class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">
                                                Check status
                                            </button>
                                        @endif
                                    @endif
                                    @if ($tpl->category === \App\Domains\Inbox\Enums\MessageTemplateCategory::WidgetGreeting)
                                        <button type="button" wire:click="applyWidgetGreeting({{ $tpl->id }})" class="rounded-md bg-sky-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-sky-700">
                                            Apply to Website Button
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
