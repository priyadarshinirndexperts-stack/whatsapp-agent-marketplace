<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <a href="{{ route('agents.index') }}" wire:navigate class="text-xs font-medium text-slate-600 hover:text-slate-900">
                &larr; Back to My Agents
            </a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">Setup: {{ $installedAgent->name }}</h1>
            <p class="text-sm text-slate-600">
                Guided non-technical setup based on the {{ $installedAgent->template?->name }} template.
            </p>
        </div>

        <span class="inline-flex w-fit rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800">
            {{ $installedAgent->status->label() }}
        </span>
    </div>

    <nav class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white p-2 shadow-sm sm:grid-cols-5">
        @foreach ([1 => '1. WhatsApp Channel', 2 => '2. Business Knowledge', 3 => '3. Preferences & Rules', 4 => '4. Website Tools (MCP)', 5 => '5. Review & Activate'] as $num => $label)
            <button
                type="button"
                wire:click="goToStep({{ $num }})"
                class="rounded-lg px-3 py-2 text-left text-xs font-medium {{ $step === $num ? 'bg-emerald-600 text-white' : 'text-slate-700 hover:bg-slate-100' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </nav>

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

    @if ($step === 1)
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Step 1: Select or Connect WhatsApp Channel</h2>
                <p class="mt-1 text-sm text-slate-600">Choose which connected WhatsApp business line this agent should handle.</p>
            </div>

            @if ($accounts->isEmpty())
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm font-medium text-amber-900">No WhatsApp channel connected yet.</p>
                    <p class="mt-1 text-xs text-amber-800">Connect your WhatsApp number in one click to activate this agent.</p>
                    <div class="mt-3">
                        @include('livewire.whats-app.partials.connect-button', [
                            'embeddedAction' => 'completeEmbeddedSignupInWizard',
                            'fallbackAction' => 'connectWhatsAppInWizard',
                            'buttonClass' => 'rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50',
                        ])
                    </div>
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($accounts as $account)
                        <label class="flex cursor-pointer items-center justify-between rounded-lg border p-4 {{ $whatsappAccountId === $account->id ? 'border-emerald-600 bg-emerald-50/40' : 'border-slate-200' }}">
                            <div class="flex items-center gap-3">
                                <input
                                    type="radio"
                                    wire:model="whatsappAccountId"
                                    value="{{ $account->id }}"
                                    class="text-emerald-600 focus:ring-emerald-600"
                                >
                                <div>
                                    <div class="text-sm font-medium text-slate-900">
                                        {{ $account->display_phone_number ?? $account->verified_name ?? 'WhatsApp Line' }}
                                    </div>
                                    <div class="text-xs text-slate-500">{{ $account->verified_name }}</div>
                                </div>
                            </div>
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                {{ $account->status->label() }}
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif

            <div class="flex justify-end border-t border-slate-100 pt-4">
                <button
                    type="button"
                    wire:click="saveChannelAndContinue"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Save &amp; Continue
                </button>
            </div>
        </section>
    @elseif ($step === 2)
        @php
            $importRunning = $websiteImport?->status->isRunning() ?? false;
        @endphp
        <form wire:submit="uploadKnowledge" class="rounded-xl border border-emerald-200 bg-white p-6 shadow-sm space-y-3">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Option 1: Upload your data</h2>
                <p class="mt-1 text-xs text-slate-600">A Word (.docx), CSV, JSON, or text file, or pasted data such as property lists, price lists, or FAQs.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <input type="file" wire:model="uploadFile" accept=".json,.csv,.txt,.docx" aria-label="Data file" class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-700">
                <select wire:model="uploadType" aria-label="Category" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    @foreach (\App\Domains\KnowledgeHub\Enums\KnowledgeSourceType::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>
            <textarea rows="3" wire:model="uploadText" placeholder="Or paste your data here" aria-label="Pasted data" class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"></textarea>
            @error('uploadFile') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            @error('uploadText') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            <button type="submit" wire:loading.attr="disabled" wire:target="uploadKnowledge,uploadFile" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">
                Import data
            </button>
        </form>

        <section
            class="rounded-xl border border-emerald-200 bg-white p-6 shadow-sm space-y-4"
            @if ($importRunning) wire:poll.3s="refreshWebsiteImport" @endif
        >
            <div>
                <h2 class="text-base font-semibold text-slate-900">Option 2: Build from your website</h2>
                <p class="mt-1 text-xs text-slate-600">
                    Paste your website address. We read your main pages and write up your services, prices, hours and FAQs for you to check and approve.
                </p>
            </div>

            @if ($importRunning)
                <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <svg class="h-5 w-5 animate-spin text-emerald-600" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"></circle>
                        <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                    </svg>
                    <div>
                        <p class="text-sm font-medium text-slate-900">{{ $websiteImport->status->label() }}&hellip;</p>
                        <p class="text-xs text-slate-500">
                            {{ $websiteImport->url }}
                            @if ($websiteImport->pages_crawled > 0)
                                &middot; {{ $websiteImport->pages_crawled }} pages read
                            @endif
                            &middot; This can take a few minutes.
                        </p>
                    </div>
                </div>
            @else
                @if ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Failed)
                    <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                        {{ $websiteImport->error_message ?? 'We could not read that website.' }}
                    </div>
                @elseif ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Completed && $websiteImport->entries_created === 0 && ! $websiteImport->failed_pages)
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                        We read {{ $websiteImport->pages_crawled }} {{ \Illuminate\Support\Str::plural('page', $websiteImport->pages_crawled) }} on {{ $websiteImport->url }} but found no services, prices, hours or FAQs. Try your services or pricing page address, or add the details below.
                    </div>
                @elseif ($websiteImport?->status === \App\Domains\KnowledgeHub\Enums\WebsiteImportStatus::Completed && $websiteDrafts->isEmpty())
                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800">
                        All entries from {{ $websiteImport->url }} have been reviewed.
                    </div>
                @endif

                @if ($websiteImport?->failed_pages)
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                        <p class="font-medium">
                            We couldn't read {{ count($websiteImport->failed_pages) }} {{ \Illuminate\Support\Str::plural('page', count($websiteImport->failed_pages)) }}. Nothing from them was saved.
                        </p>
                        <ul class="mt-1.5 space-y-0.5">
                            @foreach ($websiteImport->failed_pages as $failedPage)
                                <li class="break-all">{{ $failedPage }}</li>
                            @endforeach
                        </ul>
                        <button type="button" wire:click="retryFailedPages" wire:loading.attr="disabled" wire:target="retryFailedPages" class="mt-2 rounded-md bg-amber-600 px-3 py-1.5 font-medium text-white hover:bg-amber-700 disabled:opacity-50">
                            Try these pages again
                        </button>
                    </div>
                @endif

                <form wire:submit="startWebsiteImport" class="flex flex-col gap-2 sm:flex-row">
                    <input
                        type="text"
                        wire:model="websiteUrl"
                        placeholder="yourbusiness.com"
                        class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="startWebsiteImport"
                        class="shrink-0 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                    >
                        {{ $websiteImport ? 'Read website again' : 'Read my website' }}
                    </button>
                </form>
                @error('websiteUrl') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            @endif

            @if ($websiteDrafts->isNotEmpty())
                <div class="space-y-3 border-t border-slate-100 pt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-medium text-slate-900">
                            {{ $websiteDrafts->count() }} {{ \Illuminate\Support\Str::plural('entry', $websiteDrafts->count()) }} to review
                        </p>
                        <button type="button" wire:click="approveAllDrafts" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800">
                            Approve all
                        </button>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach ($websiteDrafts as $draft)
                            <div wire:key="draft-{{ $draft->id }}" class="rounded-lg border border-slate-200 p-4">
                                @if ($editingDraftId === $draft->id)
                                    <form wire:submit="saveDraft" class="space-y-3">
                                        <select wire:model="draftType" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs">
                                            @foreach (\App\Domains\KnowledgeHub\Enums\KnowledgeSourceType::cases() as $type)
                                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" wire:model="draftTitle" class="block w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                                        @error('draftTitle') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                        <textarea rows="5" wire:model="draftContent" class="block w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"></textarea>
                                        @error('draftContent') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                        <div class="flex justify-end gap-2">
                                            <button type="button" wire:click="cancelDraftEdit" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                                Cancel
                                            </button>
                                            <button type="submit" class="rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                                Save &amp; approve
                                            </button>
                                        </div>
                                    </form>
                                @else
                                    <div class="flex items-start justify-between gap-2">
                                        <span class="text-sm font-medium text-slate-900">{{ $draft->source->title }}</span>
                                        <span class="shrink-0 rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                            {{ $draft->source->type->label() }}
                                        </span>
                                    </div>
                                    <p class="mt-1.5 line-clamp-4 whitespace-pre-line text-xs text-slate-600">{{ $draft->content }}</p>
                                    @if (data_get($draft->metadata, 'source_url'))
                                        <p class="mt-1.5 truncate text-[11px] text-slate-400">From {{ data_get($draft->metadata, 'source_url') }}</p>
                                    @endif
                                    <div class="mt-3 flex gap-2">
                                        <button type="button" wire:click="approveDraft({{ $draft->id }})" class="rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                            Approve
                                        </button>
                                        <button type="button" wire:click="startEditingDraft({{ $draft->id }})" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Edit
                                        </button>
                                        <button type="button" wire:click="discardDraft({{ $draft->id }})" class="ml-auto text-xs font-medium text-rose-600 hover:text-rose-800">
                                            Discard
                                        </button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Step 2: Link Approved Business Knowledge</h2>
                    <p class="mt-1 text-xs text-slate-600">Select which approved Knowledge Hub entries this agent can reference.</p>
                </div>

                @if ($missingTypes !== [])
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                        Still needed before activation:
                        @foreach ($missingTypes as $missing)
                            <span class="ml-1 inline-flex rounded bg-amber-100 px-2 py-0.5 font-medium">
                                {{ \App\Domains\KnowledgeHub\Enums\KnowledgeSourceType::tryFrom($missing)?->label() ?? ucfirst($missing) }}
                            </span>
                        @endforeach
                    </div>
                @endif

                @if ($sources->isEmpty())
                    <p class="text-sm text-slate-500">No Knowledge Hub entries yet. Add one using the quick form on the right.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach ($sources as $source)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50">
                                <input
                                    type="checkbox"
                                    wire:model="linkedSourceIds"
                                    value="{{ $source->id }}"
                                    class="mt-1 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600"
                                >
                                <div class="flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-medium text-slate-900">{{ $source->title }}</span>
                                        <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                            {{ $source->type->label() }}
                                        </span>
                                    </div>
                                    <p class="mt-1 line-clamp-2 text-xs text-slate-600">
                                        {{ $source->approvedVersion?->content ?? $source->latestVersion?->content }}
                                    </p>
                                    @if ($source->approvedVersion === null)
                                        <span class="mt-1 inline-block text-[11px] font-medium text-amber-700">Pending approval in Knowledge Hub</span>
                                    @endif
                                </div>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-between border-t border-slate-100 pt-4">
                    <button type="button" wire:click="goToStep(1)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                        Back
                    </button>
                    <button type="button" wire:click="saveKnowledgeAndContinue" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        Save &amp; Continue
                    </button>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 class="text-base font-semibold text-slate-900">Quick Add &amp; Approve Business Info</h3>
                <p class="mt-1 text-xs text-slate-600">Add clinic hours, services, pricing, or FAQs right here and automatically link it.</p>

                <form wire:submit="addQuickKnowledge" class="mt-4 space-y-4">
                    <div>
                        <label for="quickType" class="block text-xs font-medium text-slate-700">Category</label>
                        <select id="quickType" wire:model="quickType" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option value="service">Service / Pricing</option>
                            <option value="policy">Policy / Hours</option>
                            <option value="faq">FAQ</option>
                            <option value="document">Document</option>
                            <option value="website">Website Page</option>
                            <option value="listing">Property Listing</option>
                        </select>
                    </div>

                    <div>
                        <label for="quickTitle" class="block text-xs font-medium text-slate-700">Title</label>
                        <input id="quickTitle" type="text" wire:model="quickTitle" placeholder="e.g. Clinic Consultation Hours & Fees" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @error('quickTitle') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="quickContent" class="block text-xs font-medium text-slate-700">Approved Details</label>
                        <textarea id="quickContent" rows="4" wire:model="quickContent" placeholder="Open Mon-Sat 9 AM - 6 PM. Dental checkup $50..." required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                        @error('quickContent') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700">
                        Add &amp; Link to Agent
                    </button>
                </form>
            </div>
        </section>
    @elseif ($step === 3)
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Step 3: Business Preferences &amp; Guardrails</h2>
                <p class="mt-1 text-xs text-slate-600">Customize tone, hours, qualification questions, and escalation rules without writing prompts.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="agentName" class="block text-sm font-medium text-slate-700">Agent Display Name</label>
                    <input id="agentName" type="text" wire:model="agentName" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error('agentName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="tone" class="block text-sm font-medium text-slate-700">Conversation Tone</label>
                    <select id="tone" wire:model="tone" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        <option value="warm_empathetic">Warm &amp; Empathetic</option>
                        <option value="professional_clear">Professional &amp; Clear</option>
                        <option value="friendly_concise">Friendly &amp; Concise</option>
                    </select>
                </div>


                <div>
                    <label for="escalationContact" class="block text-sm font-medium text-slate-700">Escalation Team / Desk</label>
                    <input id="escalationContact" type="text" wire:model="escalationContact" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error('escalationContact') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <span class="block text-sm font-medium text-slate-700">Supported Languages</span>
                <div class="mt-2 flex flex-wrap gap-4 text-sm text-slate-700">
                    @foreach (['English', 'Hindi', 'Arabic', 'Spanish'] as $lang)
                        <label class="inline-flex items-center gap-2">
                            <input type="checkbox" wire:model="languages" value="{{ $lang }}" class="rounded border-slate-300 text-emerald-600">
                            <span>{{ $lang }}</span>
                        </label>
                    @endforeach
                </div>
                @error('languages') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="qualificationQuestionsText" class="block text-sm font-medium text-slate-700">Details to Collect (one per line)</label>
                <textarea id="qualificationQuestionsText" rows="3" wire:model="qualificationQuestionsText" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
            </div>

            <div class="grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Escalation Rules</p>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="escalateMedicalAdvice" class="rounded border-slate-300 text-emerald-600">
                        <span>Always escalate medical advice or urgent symptoms</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="escalateOnHumanRequest" class="rounded border-slate-300 text-emerald-600">
                        <span>Transfer immediately when customer asks for a human</span>
                    </label>
                </div>

                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Agent Capabilities (Modular Skills)</p>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="answerApprovedFaqs" class="rounded border-slate-300 text-emerald-600">
                        <span>Clinic Info &amp; FAQs (hours, fees, doctors from Knowledge Hub)</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="capturePatientEnquiries" class="rounded border-slate-300 text-emerald-600">
                        <span>{{ $isRealEstateAgent ? 'Buyer & tenant enquiry intake (collect name, requirement & callback details)' : 'Patient Enquiry Intake (collect name, concern & callback details)' }}</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="collectBookingRequest" class="rounded border-slate-300 text-emerald-600">
                        <span>{{ $isRealEstateAgent ? 'Site visit slot check & booking' : 'Appointment Slot Check & Booking' }}</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="requireStaffApproval" class="rounded border-slate-300 text-emerald-600">
                        <span>Require staff approval before final booking confirmation</span>
                    </label>
                    @if ($isRealEstateAgent)
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" wire:model="qualifyLeads" class="rounded border-slate-300 text-emerald-600">
                            <span>Qualify leads (buy or rent, area, budget, timeline) and score them Hot, Warm or New</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" wire:model="handoverHotLeads" class="rounded border-slate-300 text-emerald-600">
                            <span>Hand hot leads to a property advisor with a summary</span>
                        </label>
                    @endif
                </div>
            </div>

            <div class="flex justify-between border-t border-slate-100 pt-4">
                <button type="button" wire:click="goToStep(2)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                    Back
                </button>
                <button type="button" wire:click="savePreferencesAndContinue" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    Save &amp; Continue
                </button>
            </div>
        </section>
    @elseif ($step === 4)
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Step 4: Website Tool Permissions (optional)</h2>
                <p class="mt-1 text-xs text-slate-600">
                    If your website or booking system has an MCP server, connect it and choose which of its tools this agent may use.
                    Nothing is allowed until you tick it. Without it, the agent uses only its built-in skills.
                </p>
            </div>

            @include('livewire.agents.partials.website-tools')

            <div class="flex justify-between border-t border-slate-100 pt-4">
                <button type="button" wire:click="goToStep(3)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                    Back
                </button>
                <button type="button" wire:click="continueToReview" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    {{ $connection ? 'Continue to Review' : 'Skip & Review' }}
                </button>
            </div>
        </section>
    @else
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Step 5: Review &amp; Activate</h2>
                <p class="mt-1 text-xs text-slate-600">Confirm all setup requirements are met before turning this agent live.</p>
            </div>

            <div class="space-y-3">
                <div class="flex items-center justify-between rounded-lg border border-slate-200 p-4">
                    <div>
                        <p class="text-sm font-medium text-slate-900">WhatsApp Channel</p>
                        <p class="text-xs text-slate-600">
                            {{ $installedAgent->whatsappAccount?->display_phone_number ?? $installedAgent->whatsappAccount?->verified_name ?? 'No connected WhatsApp line selected' }}
                        </p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $hasConnectedChannel ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                        {{ $hasConnectedChannel ? 'Ready' : 'Missing' }}
                    </span>
                </div>

                <div class="flex items-center justify-between rounded-lg border border-slate-200 p-4">
                    <div>
                        <p class="text-sm font-medium text-slate-900">Required Business Knowledge</p>
                        <p class="text-xs text-slate-600">
                            {{ $installedAgent->knowledgeSources->count() }} source(s) linked
                            @if ($missingTypes !== [])
                                &middot; Missing: {{ implode(', ', $missingTypes) }}
                            @endif
                        </p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $missingTypes === [] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                        {{ $missingTypes === [] ? 'Ready' : 'Incomplete' }}
                    </span>
                </div>

                <div class="flex items-center justify-between rounded-lg border border-slate-200 p-4">
                    <div>
                        <p class="text-sm font-medium text-slate-900">Preferences &amp; Escalation Rules</p>
                        <p class="text-xs text-slate-600">
                            Escalates to: {{ $escalationContact }}
                        </p>
                    </div>
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">Configured</span>
                </div>

                @php
                    $allowedTools = $connection?->tools->where('is_enabled', true) ?? collect();
                @endphp
                <div class="flex items-center justify-between rounded-lg border border-slate-200 p-4">
                    <div>
                        <p class="text-sm font-medium text-slate-900">Website Tools (MCP)</p>
                        <p class="text-xs text-slate-600">
                            @if (! $connection)
                                Not connected. The agent uses only its built-in skills.
                            @elseif ($allowedTools->isEmpty())
                                Connected, but no tool is allowed yet.
                            @else
                                Allowed: {{ $allowedTools->pluck('name')->implode(', ') }}
                            @endif
                        </p>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $allowedTools->isNotEmpty() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                        {{ $allowedTools->isNotEmpty() ? $allowedTools->count().' allowed' : 'Optional' }}
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                <button type="button" wire:click="goToStep(4)" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                    Back
                </button>

                <div class="flex flex-wrap gap-3">
                    <button
                        type="button"
                        wire:click="saveAsTesting"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Save in Testing Mode
                    </button>

                    <button
                        type="button"
                        wire:click="activateAgent"
                        class="rounded-lg px-5 py-2 text-sm font-medium text-white shadow-sm {{ $canActivate ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-400 hover:bg-slate-500' }}"
                    >
                        Activate Agent
                    </button>
                </div>
            </div>
        </section>
    @endif
</div>
