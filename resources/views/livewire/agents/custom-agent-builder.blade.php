<div class="space-y-6">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <a href="{{ route('agents.index') }}" wire:navigate class="text-xs font-medium text-slate-600 hover:text-slate-900">&larr; Back to My Agents</a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $agent?->name ?? 'Create your own agent' }}</h1>
            <p class="text-sm text-slate-600">Connect WhatsApp, add your knowledge, and optionally give access to your website's tools.</p>
        </div>

        @if ($agent)
            <div class="flex flex-wrap gap-2">
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800">{{ $agent->status->label() }}</span>
                <span class="rounded-full px-3 py-1 text-xs font-medium {{ $isAgentMode ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
                    {{ $isAgentMode ? 'Agent: uses website tools' : 'Bot: answers from knowledge' }}
                </span>
            </div>
        @endif
    </div>

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $statusMessage }}</div>
    @endif

    @if ($errorMessage)
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    @if (! $agent)
        <form wire:submit="createAgent" class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <div>
                <label for="name" class="block text-sm font-medium text-slate-700">Agent name</label>
                <input id="name" type="text" wire:model="name" placeholder="e.g. Order Helper" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="instructions" class="block text-sm font-medium text-slate-700">What should it do?</label>
                <textarea id="instructions" rows="4" wire:model="instructions" placeholder="e.g. Help customers of our furniture shop find products and track their orders. Be friendly and brief." class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                @error('instructions') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">Create agent</button>
        </form>
    @else
        <nav class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white p-2 shadow-sm sm:grid-cols-4">
            @foreach ([1 => '1. WhatsApp number', 2 => '2. Knowledge', 3 => '3. Website tools (MCP)', 4 => 'Review & go live'] as $number => $label)
                <button type="button" wire:click="goToStep({{ $number }})" class="rounded-lg px-3 py-2 text-left text-xs font-medium {{ $step === $number ? 'bg-emerald-600 text-white' : 'text-slate-700 hover:bg-slate-100' }}">
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        @if ($step === 1)
            <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Connect your WhatsApp number</h2>

                @if ($accounts->isNotEmpty())
                    <div class="space-y-2">
                        @foreach ($accounts as $account)
                            <label wire:key="account-{{ $account->id }}" class="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 p-3 text-sm">
                                <input type="radio" wire:model="whatsappAccountId" value="{{ $account->id }}" class="text-emerald-600">
                                <span class="font-medium text-slate-900">{{ $account->display_phone_number ?? $account->verified_name ?? 'WhatsApp line' }}</span>
                                <span class="text-xs text-slate-500">{{ $account->status->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                    @include('livewire.whats-app.partials.connect-button', [
                        'embeddedAction' => 'completeEmbeddedSignup',
                        'fallbackAction' => 'connectWhatsApp',
                        'buttonClass' => 'rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50',
                    ])
                    <button type="button" wire:click="saveChannel" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Save &amp; continue</button>
                </div>
            </section>
        @elseif ($step === 2)
            <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Add your knowledge</h2>
                    <p class="mt-1 text-xs text-slate-600">Upload a Word (.docx), JSON, CSV or text file, or paste text. PDF is not supported yet.</p>
                </div>

                <form wire:submit="uploadKnowledge" class="space-y-3">
                    <input type="file" wire:model="uploadFile" accept=".docx,.json,.csv,.txt" aria-label="Knowledge file" class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-700">
                    <textarea rows="4" wire:model="uploadText" placeholder="Or paste your text here" aria-label="Pasted knowledge" class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                    @error('uploadFile') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    @error('uploadText') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <button type="submit" wire:loading.attr="disabled" wire:target="uploadKnowledge,uploadFile" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">Import</button>
                </form>

                @if ($websiteImportAvailable)
                    <div class="space-y-3 border-t border-slate-100 pt-4" @if ($websiteImport?->status->isRunning()) wire:poll.3s @endif>
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">Or import from your website</h3>
                            <p class="text-xs text-slate-600">We read your main pages and add the facts as drafts for you to approve. This can take a few minutes.</p>
                        </div>

                        @if ($websiteImport?->status->isRunning())
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                                <p class="font-medium">{{ $websiteImport->status->label() }}&hellip;</p>
                                <p class="break-all text-slate-500">{{ $websiteImport->url }}</p>
                            </div>
                        @else
                            @if ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Failed)
                                <p class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">{{ $websiteImport->error_message }}</p>
                            @elseif ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Completed)
                                <p class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800">
                                    Read {{ $websiteImport->pages_crawled }} {{ \Illuminate\Support\Str::plural('page', $websiteImport->pages_crawled) }} and added {{ $websiteImport->entries_created }} new {{ \Illuminate\Support\Str::plural('entry', $websiteImport->entries_created) }}.
                                </p>
                            @endif

                            @if ($websiteImport?->failed_pages)
                                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                    <p class="font-medium">We couldn't read {{ count($websiteImport->failed_pages) }} {{ \Illuminate\Support\Str::plural('page', count($websiteImport->failed_pages)) }}. Nothing from them was saved.</p>
                                    <button type="button" wire:click="retryWebsitePages" class="mt-2 rounded-md bg-amber-600 px-3 py-1.5 font-medium text-white hover:bg-amber-700">Try these pages again</button>
                                </div>
                            @endif

                            <form wire:submit="importWebsite" class="flex flex-col gap-2 sm:flex-row">
                                <input type="text" wire:model="websiteUrl" placeholder="yourbusiness.com" aria-label="Website address" class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <button type="submit" wire:loading.attr="disabled" wire:target="importWebsite" class="shrink-0 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">Read website</button>
                            </form>
                            @error('websiteUrl') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        @endif
                    </div>
                @endif

                @if ($agent->knowledgeSources->isNotEmpty())
                    @php
                        $waitingCount = $agent->knowledgeSources->filter(fn ($source) => $source->latestVersion && ! $source->latestVersion->is_approved)->count();
                    @endphp
                    <div id="knowledge-entries" class="space-y-2 border-t border-slate-100 pt-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium text-slate-900">
                                {{ $agent->knowledgeSources->count() }} {{ \Illuminate\Support\Str::plural('entry', $agent->knowledgeSources->count()) }}
                                @if ($waitingCount > 0)
                                    <span class="ml-1 text-xs font-medium text-amber-700">&middot; {{ $waitingCount }} waiting for approval</span>
                                @endif
                            </p>
                            @if ($waitingCount > 0)
                                <button type="button" wire:click="approveAllKnowledge" wire:loading.attr="disabled" wire:target="approveAllKnowledge" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 disabled:opacity-50">
                                    <span wire:loading.remove wire:target="approveAllKnowledge">Approve all ({{ $waitingCount }})</span>
                                    <span wire:loading wire:target="approveAllKnowledge">Approving&hellip;</span>
                                </button>
                            @else
                                <span class="rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-800">All entries approved</span>
                            @endif
                        </div>
                        @if ($statusMessage)
                            <p class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">{{ $statusMessage }}</p>
                        @endif
                        @foreach ($agent->knowledgeSources as $source)
                            <div wire:key="source-{{ $source->id }}" class="flex items-start justify-between gap-3 rounded-lg border border-slate-200 p-3">
                                <div>
                                    <p class="text-sm font-medium text-slate-900">{{ $source->title }}
                                        <span class="ml-1 text-[11px] font-medium {{ $source->latestVersion?->is_approved ? 'text-emerald-700' : 'text-amber-700' }}">
                                            {{ $source->latestVersion?->is_approved ? 'Approved' : 'Waiting for approval' }}
                                        </span>
                                    </p>
                                    <p class="mt-1 line-clamp-2 text-xs text-slate-600">{{ $source->latestVersion?->content }}</p>
                                </div>
                                <button type="button" wire:click="removeKnowledge({{ $source->id }})" wire:confirm="Remove this entry from the agent?" class="shrink-0 text-xs font-medium text-rose-600 hover:text-rose-800">Remove</button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <button type="button" wire:click="goToStep(3)" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Continue</button>
                </div>
            </section>
        @elseif ($step === 3)
            <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Give access to your website's tools (optional)</h2>
                    <p class="mt-1 text-xs text-slate-600">If your website has an MCP server, your agent can use its tools. Without it, your agent answers from knowledge only.</p>
                </div>

                @include('livewire.agents.partials.website-tools')

                <div class="flex justify-end border-t border-slate-100 pt-4">
                    <button type="button" wire:click="goToStep(4)" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        {{ $connection ? 'Continue' : 'Skip and continue' }}
                    </button>
                </div>
            </section>
        @else
            <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Review &amp; go live</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-xs text-slate-500">WhatsApp</dt><dd class="font-medium text-slate-900">{{ $agent->whatsappAccount?->display_phone_number ?? 'Not connected' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Approved knowledge</dt><dd class="font-medium text-slate-900">{{ $agent->knowledgeSources->filter(fn ($source) => $source->approvedVersion !== null)->count() }} entries</dd></div>
                    <div><dt class="text-xs text-slate-500">Website tools</dt><dd class="font-medium text-slate-900">{{ $connection?->tools->where('is_enabled', true)->count() ?? 0 }} switched on</dd></div>
                </dl>

                <form wire:submit="saveProfile" class="space-y-3 border-t border-slate-100 pt-4">
                    <input type="text" wire:model="name" aria-label="Agent name" class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error('name') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <textarea rows="4" wire:model="instructions" aria-label="Agent instructions" class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                    @error('instructions') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Save details</button>
                </form>

                <div class="flex justify-end border-t border-slate-100 pt-4">
                    @if ($agent->status === \App\Domains\Marketplace\Enums\InstalledAgentStatus::Active)
                        <button type="button" wire:click="pause" class="rounded-lg border border-amber-300 px-4 py-2 text-sm font-medium text-amber-800 hover:bg-amber-50">Pause agent</button>
                    @else
                        <button type="button" wire:click="activate" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">Go live</button>
                    @endif
                </div>
            </section>
        @endif
    @endif
</div>
