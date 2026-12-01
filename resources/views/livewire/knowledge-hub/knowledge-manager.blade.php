<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Business Knowledge Hub</h1>
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($alerts->isNotEmpty())
        <section class="rounded-xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="text-sm font-semibold text-amber-950">Knowledge Health Alerts ({{ $alerts->count() }})</h2>
            <ul class="mt-3 space-y-2 text-xs text-amber-900">
                @foreach ($alerts as $alert)
                    <li class="flex items-start gap-2">
                        <span
                            class="rounded bg-amber-200 px-1.5 py-0.5 font-semibold uppercase text-amber-950">{{ $alert->type->label() }}</span>
                        <span>{{ $alert->message }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        @if ($canManage)
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-1">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div class="inline-flex rounded-lg bg-slate-100 p-1 text-xs font-medium">
                        <button type="button" wire:click="setEntryMode('import')"
                            class="rounded-md px-2.5 py-1 {{ $entryMode !== 'website' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                            Upload Data
                        </button>
                        <button type="button" wire:click="setEntryMode('website')"
                            class="rounded-md px-2.5 py-1 {{ $entryMode === 'website' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                            Website URL
                        </button>
                    </div>

                    @if ($editingSourceId && $entryMode === 'single')
                        <button type="button" wire:click="cancelEditing" class="text-xs text-slate-500 hover:text-slate-900">
                            Cancel
                        </button>
                    @endif
                </div>

                @if ($entryMode === 'single')
                    <button type="button" wire:click="setEntryMode('import')"
                        class="mt-3 text-xs font-medium text-emerald-700 hover:underline">
                        &larr; Upload a file instead
                    </button>
                    <form wire:submit="saveSource" class="mt-3 space-y-4">
                        <div>
                            <label for="type" class="block text-xs font-medium text-slate-700">Category</label>
                            <select id="type" wire:model="type"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <option value="faq">FAQ</option>
                                <option value="service">Service / Pricing</option>
                                <option value="policy">Policy / Hours</option>
                                <option value="document">Document</option>
                                <option value="website">Website Page</option>
                                <option value="listing">Property Listing</option>
                            </select>
                        </div>

                        <div>
                            <label for="title" class="block text-xs font-medium text-slate-700">Title</label>
                            <input id="title" type="text" wire:model="title" placeholder="e.g. Dental Consultation Pricing"
                                required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('title')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="content" class="block text-xs font-medium text-slate-700">Approved Information</label>
                            <textarea id="content" rows="5" wire:model="content" placeholder="Enter accurate, approved facts..."
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                            @error('content')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" wire:model="isShared" class="rounded border-slate-300 text-emerald-600">
                                <span>Share across authorized workspace agents</span>
                            </label>
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" wire:model="approveImmediately"
                                    class="rounded border-slate-300 text-emerald-600">
                                <span>Approve immediately for live agents</span>
                            </label>
                        </div>

                        <button type="submit"
                            class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                            {{ $editingSourceId ? 'Save New Version' : 'Save Knowledge Entry' }}
                        </button>
                    </form>
                @elseif ($entryMode === 'import')
                    <form wire:submit="importBulk" class="mt-4 space-y-4">
                        <p class="text-xs text-slate-600">
                            Upload a Word (.docx), CSV, JSON, or text file, or paste your data.
                            <button type="button" wire:click="setEntryMode('single')"
                                class="font-medium text-emerald-700 hover:underline">Or type one entry</button>.
                        </p>

                        <div>
                            <label for="importDefaultType" class="block text-xs font-medium text-slate-700">Default Category (if
                                omitted)</label>
                            <select id="importDefaultType" wire:model="importDefaultType"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <option value="faq">FAQ</option>
                                <option value="service">Service / Pricing</option>
                                <option value="policy">Policy / Hours</option>
                                <option value="document">Document</option>
                                <option value="website">Website Page</option>
                                <option value="listing">Property Listing</option>
                            </select>
                        </div>

                        <div>
                            <label for="importFile" class="block text-xs font-medium text-slate-700">Upload Word, CSV, JSON or
                                Text File</label>
                            <input id="importFile" type="file" wire:model="importFile" accept=".json,.csv,.txt,.docx"
                                class="mt-1 block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                            @error('importFile')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <div class="flex items-center justify-between">
                                <label for="importJson" class="block text-xs font-medium text-slate-700">Or Paste Your
                                    Data</label>
                                <button type="button" wire:click="loadSampleImport"
                                    class="text-xs font-medium text-emerald-700 hover:underline">
                                    Load Sample JSON
                                </button>
                            </div>
                            <textarea id="importJson" rows="6" wire:model="importJson"
                                placeholder='[{"question": "Clinic timings?", "answer": "Mon-Sat 9 AM to 6 PM"}]'
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"></textarea>
                            @error('importJson')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="importApproveImmediately"
                                class="rounded border-slate-300 text-emerald-600">
                            <span>Approve immediately (otherwise review first)</span>
                        </label>

                        <button type="submit" wire:loading.attr="disabled"
                            class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">
                            <span wire:loading.remove wire:target="importBulk,importFile">Import Knowledge Items</span>
                            <span wire:loading wire:target="importBulk,importFile">Importing...</span>
                        </button>
                    </form>
                @else
                    <div class="mt-4 space-y-4" @if ($websiteImport?->status->isRunning()) wire:poll.3s @endif>
                        <p class="text-xs text-slate-600">
                            Paste your website address. We read your main pages and save the facts as drafts for you to approve.
                            This can take a few minutes.
                        </p>

                        @if ($websiteImport?->status->isRunning())
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                                <p class="font-medium">{{ $websiteImport->status->label() }}&hellip;</p>
                                <p class="break-all text-slate-500">{{ $websiteImport->url }}</p>
                            </div>
                        @else
                            @if ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Failed)
                                <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                                    {{ $websiteImport->error_message }}
                                </div>
                            @elseif ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Completed)
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800">
                                    Read {{ $websiteImport->pages_crawled }}
                                    {{ \Illuminate\Support\Str::plural('page', $websiteImport->pages_crawled) }} and added
                                    {{ $websiteImport->entries_created }} new
                                    {{ \Illuminate\Support\Str::plural('entry', $websiteImport->entries_created) }}.
                                </div>
                            @endif

                            @if ($websiteImport?->failed_pages)
                                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                    <p class="font-medium">We couldn't read {{ count($websiteImport->failed_pages) }}
                                        {{ \Illuminate\Support\Str::plural('page', count($websiteImport->failed_pages)) }}. Nothing from
                                        them was saved.
                                    </p>
                                    <ul class="mt-1.5 space-y-0.5">
                                        @foreach ($websiteImport->failed_pages as $failedPage)
                                            <li class="break-all">{{ $failedPage }}</li>
                                        @endforeach
                                    </ul>
                                    <button type="button" wire:click="retryFailedPages"
                                        class="mt-2 rounded-md bg-amber-600 px-3 py-1.5 font-medium text-white hover:bg-amber-700">
                                        Try these pages again
                                    </button>
                                </div>
                            @endif

                            <form wire:submit="importFromWebsite" class="space-y-3">
                                <div>
                                    <label for="importUrl" class="block text-xs font-medium text-slate-700">Website URL</label>
                                    <input id="importUrl" type="text" wire:model="importUrl" placeholder="yourbusiness.com" required
                                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                    @error('importUrl')
                                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>

                                <button type="submit" wire:loading.attr="disabled"
                                    class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="importFromWebsite">Read Website</span>
                                    <span wire:loading wire:target="importFromWebsite">Starting...</span>
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        <section class="{{ $canManage ? 'lg:col-span-2' : 'lg:col-span-3' }} space-y-4">
            @if ($canManage && $draftCount > 0)
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm text-amber-900">{{ $draftCount }} imported
                        {{ \Illuminate\Support\Str::plural('entry', $draftCount) }} waiting for your review.
                    </p>
                    <button type="button" wire:click="approveAllDrafts"
                        class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800">
                        Approve all
                    </button>
                </div>
            @endif

            @if ($sources->isEmpty())
                <div class="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
                    No Knowledge Hub entries yet. Add your clinic hours, services, and FAQs so agents only share verified
                    details.
                </div>
            @else
                @foreach ($sources as $source)
                    @php
                        $latest = $source->latestVersion;
                        $approved = $source->approvedVersion;
                        $hasPendingDraft = $latest && !$latest->is_approved;
                    @endphp
                    <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                        {{ $source->type->label() }}
                                    </span>
                                    <h3 class="text-base font-semibold text-slate-900">{{ $source->title }}</h3>
                                    @if ($approved)
                                        <span
                                            class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800">
                                            Approved v{{ $approved->version }}
                                        </span>
                                    @endif
                                    @if ($hasPendingDraft)
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                            Draft v{{ $latest->version }} Pending Approval
                                        </span>
                                    @endif
                                </div>

                                <p class="mt-2 text-sm text-slate-700">
                                    {{ $latest?->content }}
                                </p>

                                <p class="mt-2 text-xs text-slate-500">
                                    Last verified: {{ $source->last_verified_at?->diffForHumans() ?? 'Never' }}
                                </p>
                            </div>

                            @if ($canManage)
                                <div class="flex flex-wrap gap-2 shrink-0">
                                    @if ($hasPendingDraft && $latest)
                                        <button type="button" wire:click="approveVersion({{ $latest->id }})"
                                            class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                            Approve v{{ $latest->version }}
                                        </button>
                                    @endif
                                    <button type="button" wire:click="startEditing({{ $source->id }})"
                                        class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                        Edit / New Version
                                    </button>
                                    <button type="button" wire:click="markVerified({{ $source->id }})"
                                        class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                        Verify
                                    </button>
                                    <button type="button" wire:click="toggleHistory({{ $source->id }})"
                                        class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                        History ({{ $source->versions->count() }})
                                    </button>
                                    <button type="button" wire:click="deleteSource({{ $source->id }})"
                                        class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                        Delete
                                    </button>
                                </div>
                            @endif
                        </div>

                        @if ($historySourceId === $source->id)
                            <div class="mt-4 border-t border-slate-100 pt-3">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Version History</p>
                                <div class="mt-2 space-y-2">
                                    @foreach ($source->versions as $version)
                                        <div class="rounded-lg bg-slate-50 p-3 text-xs">
                                            <div class="flex items-center justify-between">
                                                <span class="font-semibold text-slate-800">
                                                    Version {{ $version->version }}
                                                    ({{ $version->is_approved ? 'Approved' : 'Draft' }})
                                                </span>
                                                <span class="text-slate-500">{{ $version->created_at?->diffForHumans() }}</span>
                                            </div>
                                            <p class="mt-1 text-slate-700">{{ $version->content }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </article>
                @endforeach
            @endif
        </section>
    </div>
</div>