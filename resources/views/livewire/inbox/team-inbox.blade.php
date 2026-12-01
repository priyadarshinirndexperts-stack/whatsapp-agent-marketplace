<div class="space-y-6" wire:poll.5s>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Team Inbox &amp; Approvals</h1>
            <p class="mt-1 text-sm text-slate-600">
                Monitor live WhatsApp chats, take over from AI anytime, leave internal staff notes, and approve pending bookings.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-900">
                {{ $pendingApprovals->count() }} pending approval(s)
            </span>
        </div>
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

    @if ($pendingApprovals->isNotEmpty())
        <section class="rounded-xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="text-sm font-semibold text-amber-950">Staff Approval Queue ({{ $pendingApprovals->count() }})</h2>
            <p class="mt-0.5 text-xs text-amber-800">Consequential bookings wait here until a team member approves or declines them.</p>

            <div class="mt-3 space-y-2.5">
                @foreach ($pendingApprovals as $approval)
                    <div class="flex flex-col justify-between gap-3 rounded-lg border border-amber-200 bg-white p-3.5 sm:flex-row sm:items-center">
                        <div>
                            <p class="text-sm font-medium text-slate-900">{{ $approval->summary }}</p>
                            <p class="text-xs text-slate-500">
                                Contact: {{ $approval->conversation?->contact?->name ?? $approval->payload['patient_name'] ?? 'Patient' }}
                                ({{ $approval->conversation?->contact?->phone ?? $approval->payload['patient_phone'] ?? '' }})
                            </p>
                        </div>

                        <div class="flex shrink-0 gap-2">
                            <button
                                type="button"
                                wire:click="approveAction({{ $approval->id }})"
                                class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700"
                            >
                                Approve &amp; Confirm
                            </button>
                            <button
                                type="button"
                                wire:click="rejectAction({{ $approval->id }})"
                                class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50"
                            >
                                Reject
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid items-start gap-5 lg:grid-cols-12">
        <!-- Conversation List -->
        <aside class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm lg:col-span-3">
            <div class="space-y-3 border-b border-slate-200 p-3.5">
                <input
                    type="search"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Search contact or message..."
                    class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-emerald-600 focus:outline-none"
                >

                <div class="flex flex-wrap gap-1.5 text-xs">
                    @foreach (array_merge([
                        'all' => 'All',
                        'human' => 'Needs Human',
                        'ai' => 'AI Active',
                    ], $tracksLeads ? ['hot' => 'Hot Leads'] : [], [
                        'resolved' => 'Resolved',
                    ]) as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('filter', '{{ $key }}')"
                            class="rounded-full px-2.5 py-1 font-medium {{ $filter === $key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="max-h-[540px] divide-y divide-slate-100 overflow-y-auto">
                @forelse ($conversations as $conv)
                    @php
                        $isSelected = $selected?->id === $conv->id;
                        $modeBadge = match ($conv->handling_mode) {
                            \App\Domains\Inbox\Enums\ConversationHandlingMode::Human => 'bg-amber-100 text-amber-800',
                            \App\Domains\Inbox\Enums\ConversationHandlingMode::Paused => 'bg-slate-200 text-slate-700',
                            default => 'bg-emerald-100 text-emerald-800',
                        };
                    @endphp
                    <button
                        type="button"
                        wire:click="selectConversation({{ $conv->id }})"
                        class="w-full p-4 text-left transition hover:bg-slate-50 {{ $isSelected ? 'bg-emerald-50/60' : '' }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate text-sm font-semibold text-slate-900">
                                {{ $conv->contact?->name ?: $conv->contact?->phone ?: 'Unknown Contact' }}
                            </span>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium {{ $modeBadge }}">
                                {{ $conv->handling_mode->label() }}
                            </span>
                        </div>
                        @if ($leadTemperature = $conv->contact?->leadTemperature())
                            <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] font-medium {{ $leadTemperature->badgeClasses() }}">
                                {{ $leadTemperature->label() }}
                            </span>
                        @endif
                        <p class="mt-1 truncate text-xs text-slate-600">
                            {{ $conv->last_message_preview ?? 'No messages yet' }}
                        </p>
                        <div class="mt-1.5 flex items-center justify-between text-[11px] text-slate-400">
                            <span>{{ $conv->installedAgent?->name ?? 'Unassigned Agent' }}</span>
                            <span>{{ $conv->last_message_at?->diffForHumans() }}</span>
                        </div>
                    </button>
                @empty
                    <div class="p-6 text-center text-sm text-slate-500">
                        No conversations match this filter.
                    </div>
                @endforelse
            </div>
        </aside>

        <!-- Active Conversation Thread + Context -->
        <section class="min-w-0 lg:col-span-9">
            @if (! $selected)
                <div class="flex h-96 items-center justify-center rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500 shadow-sm">
                    Select a conversation on the left to view messages, take over from AI, or leave notes.
                </div>
            @else
                <div class="grid items-start gap-5 xl:grid-cols-12">
                    <!-- Thread Pane -->
                    <div class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm xl:col-span-8 xl:h-[630px]">
                        <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
                            <div class="min-w-0">
                                <h2 class="truncate text-base font-semibold text-slate-900">
                                    {{ $selected->contact?->name ?: $selected->contact?->phone }}
                                </h2>
                                <p class="truncate text-xs text-slate-500">
                                    {{ $selected->contact?->phone }} &middot;
                                    Assigned: {{ $selected->assignedUser?->name ?? 'Unassigned' }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($selected->handling_mode === \App\Domains\Inbox\Enums\ConversationHandlingMode::Ai)
                                    <button type="button" wire:click="takeOver" class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-700">
                                        Take Over (Pause AI)
                                    </button>
                                @else
                                    <button type="button" wire:click="returnToAi" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                                        Return to AI
                                    </button>
                                @endif

                                <button type="button" wire:click="assignToMe" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    Assign to Me
                                </button>

                                <button type="button" wire:click="toggleResolved" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    {{ $selected->status === \App\Domains\Inbox\Enums\ConversationStatus::Resolved ? 'Reopen' : 'Resolve' }}
                                </button>
                            </div>
                        </div>

                        <!-- Messages -->
                        <div
                            x-data
                            x-init="$el.scrollTop = $el.scrollHeight"
                            class="min-h-[320px] flex-1 space-y-3 overflow-y-auto bg-slate-50/70 p-4"
                        >
                            @foreach ($selected->messages as $msg)
                                @php
                                    $isInbound = $msg->direction === \App\Domains\Inbox\Enums\MessageDirection::Inbound;
                                    $isHuman = $msg->sender_type === \App\Domains\Inbox\Enums\MessageSenderType::Human;
                                @endphp
                                <div class="flex {{ $isInbound ? 'justify-start' : 'justify-end' }}">
                                    <div class="max-w-[82%] rounded-xl px-3.5 py-2.5 text-sm shadow-sm {{ $isInbound ? 'border border-slate-200 bg-white text-slate-900' : ($isHuman ? 'bg-slate-900 text-white' : 'bg-emerald-600 text-white') }}">
                                        <p class="whitespace-pre-line break-words">{{ $msg->body }}</p>
                                        <div class="mt-1 flex items-center gap-2 text-[10px] {{ $isInbound ? 'text-slate-400' : 'text-white/80' }}">
                                            <span>
                                                @if ($isInbound)
                                                    Customer
                                                @elseif ($isHuman)
                                                    {{ $msg->senderUser?->name ?? 'Staff' }} (Human)
                                                @else
                                                    {{ $selected->installedAgent?->name ?? 'AI Agent' }}
                                                @endif
                                            </span>
                                            @if ($msg->delivery_status)
                                                <span>&middot; {{ $msg->delivery_status }}</span>
                                            @endif
                                            @if ($msg->delivery_status === 'failed')
                                                <button type="button" wire:click="retryFailedMessage({{ $msg->id }})" class="ml-1 rounded bg-white px-2 py-0.5 text-[10px] font-semibold text-rose-700 shadow-sm hover:bg-rose-50">
                                                    Retry
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Manual Staff Reply / 24h Template Sender -->
                        @if ($selected->contact?->isOptedOut())
                            <div class="border-t border-slate-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">
                                Contact has opted out (STOP). Outbound WhatsApp replies and templates are blocked until they reply START.
                            </div>
                        @elseif ($selected->contact?->isWithinMessagingWindow())
                            <form wire:submit="sendReply" class="border-t border-slate-200 p-4 space-y-2.5">
                                @if ($quickReplyTemplates->isNotEmpty())
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-[11px] font-medium text-slate-500">Quick replies:</span>
                                        @foreach ($quickReplyTemplates as $tpl)
                                            <button
                                                type="button"
                                                wire:click="applyQuickReplyTemplate({{ $tpl->id }})"
                                                class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-medium text-slate-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800"
                                            >
                                                {{ $tpl->name }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="flex gap-2">
                                    <input
                                        type="text"
                                        wire:model="replyBody"
                                        placeholder="Reply as staff (automatically pauses AI)..."
                                        required
                                        class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none"
                                    >
                                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                                        Send
                                    </button>
                                </div>
                            </form>
                        @else
                            <form wire:submit="sendTemplateReply" class="border-t border-amber-200 bg-amber-50/70 p-4 space-y-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs font-semibold text-amber-950">
                                        24h Customer Window Closed &middot; Send Approved WhatsApp Template
                                    </p>
                                    <span class="text-[11px] text-amber-800">Free-form text is blocked by Meta after 24 hours</span>
                                </div>
                                @if ($whatsAppTemplates->isNotEmpty())
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-[11px] font-medium text-amber-900">Saved presets:</span>
                                        @foreach ($whatsAppTemplates as $tpl)
                                            <button
                                                type="button"
                                                wire:click="selectWhatsAppTemplate({{ $tpl->id }})"
                                                class="rounded-full border border-amber-300 bg-white px-2.5 py-0.5 text-[11px] font-medium text-amber-900 hover:bg-amber-100"
                                            >
                                                {{ $tpl->name }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="grid gap-2 sm:grid-cols-3">
                                    <input
                                        type="text"
                                        wire:model="templateName"
                                        placeholder="Template name (e.g. appointment_reminder)"
                                        required
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    >
                                    <input
                                        type="text"
                                        wire:model="templateLanguage"
                                        placeholder="en_US"
                                        required
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    >
                                    <input
                                        type="text"
                                        wire:model="templateParam"
                                        placeholder="Optional {{1}} variable (e.g. Riya)"
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    >
                                </div>
                                @error('templateName') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                <div class="flex justify-end">
                                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                                        Send Approved Template
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>

                    <!-- Context, Tags, Internal Notes & Escalations -->
                    <div class="min-w-0 space-y-4 xl:col-span-4">
                        @if ($tracksLeads && $selected->contact)
                            @php
                                $selectedLeadTemperature = $selected->contact->leadTemperature();
                                $selectedLeadDetails = $selected->contact->leadDetails();
                            @endphp
                            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Property Lead</h3>
                                    @if ($selectedLeadTemperature)
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $selectedLeadTemperature->badgeClasses() }}" title="{{ $selectedLeadTemperature->description() }}">
                                            {{ $selectedLeadTemperature->label() }}
                                        </span>
                                    @endif
                                </div>
                                @if ($selectedLeadDetails === [])
                                    <p class="text-xs text-slate-500">The AI has not collected any requirements yet.</p>
                                @else
                                    <dl class="space-y-1 text-xs">
                                        @foreach (\App\Domains\Inbox\Services\LeadQualificationService::FIELDS as $field => $label)
                                            <div class="flex justify-between gap-3">
                                                <dt class="text-slate-500">{{ $label }}</dt>
                                                <dd class="text-right font-medium {{ isset($selectedLeadDetails[$field]) ? 'text-slate-900' : 'text-slate-300' }}">
                                                    {{ $selectedLeadDetails[$field] ?? 'Not yet known' }}
                                                </dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                            </div>
                        @endif

                        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Customer Context</h3>
                            <div class="text-xs space-y-1 text-slate-700">
                                <p><strong>24h Window:</strong> {{ $selected->contact?->isWithinMessagingWindow() ? 'Active' : 'Closed (Template required)' }}</p>
                                <p><strong>Status:</strong> {{ $selected->status->label() }}</p>
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($selected->tags ?? [] as $tag)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-700">
                                        {{ $tag }}
                                        <button type="button" wire:click="removeTag('{{ addslashes($tag) }}')" class="text-slate-400 hover:text-rose-600">&times;</button>
                                    </span>
                                @endforeach
                            </div>

                            <form wire:submit="addTag" class="flex gap-1.5">
                                <input type="text" wire:model="newTag" placeholder="Add tag..." class="min-w-0 flex-1 rounded-lg border border-slate-300 px-2.5 py-1 text-xs focus:border-emerald-600 focus:outline-none">
                                <button type="submit" class="shrink-0 rounded-lg bg-slate-800 px-2.5 py-1 text-xs font-medium text-white hover:bg-slate-700">Add</button>
                            </form>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Internal Staff Notes</h3>
                            <form wire:submit="addNote" class="space-y-2">
                                <textarea rows="2" wire:model="noteBody" placeholder="Add private team note..." required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs focus:border-emerald-600 focus:outline-none"></textarea>
                                <button type="submit" class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    Save Note
                                </button>
                            </form>

                            <div class="max-h-40 space-y-2 overflow-y-auto pr-1">
                                @forelse ($selected->notes as $note)
                                    <div class="rounded-lg bg-amber-50 p-2.5 text-xs text-amber-950">
                                        <p>{{ $note->body }}</p>
                                        <p class="mt-1 text-[10px] text-amber-800">{{ $note->author?->name ?? 'AI assistant' }} &middot; {{ $note->created_at?->diffForHumans() }}</p>
                                    </div>
                                @empty
                                    <p class="text-xs text-slate-400">No internal notes yet.</p>
                                @endforelse
                            </div>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Handover History</h3>
                            <div class="max-h-48 space-y-2.5 overflow-y-auto pr-1">
                                @forelse ($selected->escalations as $esc)
                                    <div class="border-l-2 border-amber-400 pl-2.5 text-xs text-slate-600">
                                        <p class="font-medium text-slate-800">{{ ucfirst($esc->triggered_by) }}: {{ $esc->from_mode }} &rarr; {{ $esc->to_mode }}</p>
                                        <p>{{ $esc->reason }}</p>
                                    </div>
                                @empty
                                    <p class="text-xs text-slate-400">No handovers yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </section>
    </div>
</div>
