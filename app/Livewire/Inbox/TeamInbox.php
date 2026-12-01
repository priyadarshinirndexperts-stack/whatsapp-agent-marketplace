<?php

namespace App\Livewire\Inbox;

use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\LeadTemperature;
use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Exceptions\ApprovalAlreadyReviewedException;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Inbox\Services\ApprovalService;
use App\Domains\Inbox\Services\HandoverService;
use App\Domains\Inbox\Services\LeadQualificationService;
use App\Domains\Inbox\Services\MessageTemplateLibraryService;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Models\Business;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('Team Inbox & Approvals')]
class TeamInbox extends Component
{
    public string $search = '';

    public string $filter = 'all';

    public ?int $selectedConversationId = null;

    public string $replyBody = '';

    public string $templateName = '';

    public string $templateLanguage = 'en_US';

    public string $templateParam = '';

    public string $noteBody = '';

    public string $newTag = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $business = Auth::user()?->currentBusiness();

        if ($business instanceof Business) {
            $requestedId = request()->integer('conversation');

            if ($requestedId > 0 && $business->conversations()->whereKey($requestedId)->exists()) {
                $this->selectedConversationId = $requestedId;

                return;
            }

            $this->selectedConversationId = $business->conversations()
                ->latest('last_message_at')
                ->latest('id')
                ->value('id');
        }
    }

    /**
     * Select a conversation thread to inspect and reply to.
     */
    public function selectConversation(int $conversationId): void
    {
        $this->statusMessage = null;
        $business = $this->requireBusiness();
        $conversation = $business->conversations()->findOrFail($conversationId);

        $this->selectedConversationId = $conversation->getKey();
    }

    /**
     * Assign the active conversation to the signed-in staff member.
     */
    public function assignToMe(): void
    {
        $this->statusMessage = null;
        $user = $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $conversation->update(['assigned_user_id' => $user->getKey()]);
        $this->statusMessage = 'Conversation assigned to you.';
    }

    /**
     * Take over the conversation from the AI agent.
     */
    public function takeOver(HandoverService $handover): void
    {
        $this->statusMessage = null;
        $user = $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $handover->takeOver($conversation, $user);
        $this->statusMessage = 'You took over this conversation. AI replies are now paused.';
    }

    /**
     * Return the conversation back to the AI agent.
     */
    public function returnToAi(HandoverService $handover): void
    {
        $this->statusMessage = null;
        $user = $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $handover->returnToAi($conversation, $user);
        $this->statusMessage = 'Conversation returned to AI handling.';
    }

    /**
     * Toggle conversation status between Open and Resolved.
     */
    public function toggleResolved(): void
    {
        $this->statusMessage = null;
        $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $next = $conversation->status === ConversationStatus::Resolved
            ? ConversationStatus::Open
            : ConversationStatus::Resolved;

        $conversation->update(['status' => $next]);
        $this->statusMessage = $next === ConversationStatus::Resolved
            ? 'Conversation marked as resolved.'
            : 'Conversation reopened.';
    }

    /**
     * Send a manual staff reply in the selected conversation.
     */
    public function sendReply(HandoverService $handover): void
    {
        $this->statusMessage = null;
        $user = $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $validated = $this->validate([
            'replyBody' => ['required', 'string', 'max:2000'],
        ]);

        $message = $handover->sendHumanReply($conversation, $user, $validated['replyBody']);
        $this->replyBody = '';

        $this->statusMessage = match ($message->delivery_status) {
            'blocked_opted_out' => 'Reply blocked: contact has opted out (STOP) of WhatsApp messages.',
            'blocked_window_closed' => 'Reply blocked: 24-hour WhatsApp messaging window is closed.',
            'failed' => 'Reply saved locally, but WhatsApp delivery failed.',
            default => 'Reply sent.',
        };
    }

    /**
     * Send an approved Meta WhatsApp template message when the 24-hour reply window is closed.
     */
    public function sendTemplateReply(HandoverService $handover): void
    {
        $this->statusMessage = null;
        $user = $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $validated = $this->validate([
            'templateName' => ['required', 'string', 'max:120'],
            'templateLanguage' => ['required', 'string', 'max:20'],
            'templateParam' => ['nullable', 'string', 'max:400'],
        ]);

        $params = trim((string) ($validated['templateParam'] ?? '')) !== ''
            ? [$validated['templateParam']]
            : [];

        $message = $handover->sendHumanTemplate(
            conversation: $conversation,
            staff: $user,
            templateName: $validated['templateName'],
            languageCode: $validated['templateLanguage'],
            bodyParams: $params,
        );

        $this->templateParam = '';
        $this->statusMessage = match ($message->delivery_status) {
            'blocked_opted_out' => 'Template blocked: contact has opted out (STOP) of WhatsApp messages.',
            'failed' => 'Template saved locally, but Meta delivery failed. Verify the template name and language.',
            default => 'Approved WhatsApp template sent.',
        };
    }

    /**
     * Populate the manual reply input with a quick-reply template from the workspace library.
     */
    public function applyQuickReplyTemplate(int $templateId): void
    {
        $this->requireOperator();
        $business = $this->requireBusiness();
        $template = $business->messageTemplates()
            ->where('is_active', true)
            ->findOrFail($templateId);

        $this->replyBody = $template->body;
    }

    /**
     * Fill the 24h-closed WhatsApp template fields from a saved Meta template preset.
     */
    public function selectWhatsAppTemplate(int $templateId): void
    {
        $this->requireOperator();
        $business = $this->requireBusiness();
        $template = $business->messageTemplates()
            ->where('is_active', true)
            ->findOrFail($templateId);

        $this->templateName = $template->name;
        $this->templateLanguage = $template->language;
    }

    /**
     * Retry delivering a failed outbound WhatsApp message through the connected business line.
     */
    public function retryFailedMessage(int $messageId, WhatsAppCloudClient $whatsAppClient): void
    {
        $this->statusMessage = null;
        $this->requireOperator();
        $conversation = $this->requireSelectedConversation();
        $conversation->loadMissing(['contact', 'whatsappAccount']);

        $message = $conversation->messages()
            ->where('delivery_status', 'failed')
            ->findOrFail($messageId);

        $contact = $conversation->contact;
        $account = $conversation->resolveWhatsAppAccount();

        if ($contact?->isOptedOut()) {
            $this->statusMessage = 'Retry blocked: contact has opted out (STOP).';

            return;
        }

        if (! $account instanceof WhatsAppAccount || $account->status !== WhatsAppAccountStatus::Connected) {
            $this->statusMessage = 'Cannot retry yet: reconnect your WhatsApp Channel first.';

            return;
        }

        try {
            $response = $whatsAppClient->sendTextMessage($account, (string) $contact?->phone, $message->body);
            $wamid = data_get($response, 'messages.0.id');

            $message->update([
                'wamid' => is_string($wamid) && $wamid !== '' ? $wamid : $message->wamid,
                'delivery_status' => 'sent',
            ]);

            $this->statusMessage = 'Message delivered to WhatsApp.';
        } catch (Throwable) {
            $this->statusMessage = 'Retry failed: check WhatsApp Channel connection.';
        }
    }

    /**
     * Save an internal team note (never sent to the customer).
     */
    public function addNote(): void
    {
        $this->statusMessage = null;
        $user = $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $validated = $this->validate([
            'noteBody' => ['required', 'string', 'max:1000'],
        ]);

        ConversationNote::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => $user->getKey(),
            'body' => $validated['noteBody'],
        ]);

        $this->noteBody = '';
        $this->statusMessage = 'Internal note added.';
    }

    /**
     * Attach a short tag to the selected conversation.
     */
    public function addTag(): void
    {
        $this->requireOperator();
        $conversation = $this->requireSelectedConversation();

        $validated = $this->validate([
            'newTag' => ['required', 'string', 'max:32'],
        ]);

        $tag = trim($validated['newTag']);
        $tags = is_array($conversation->tags) ? $conversation->tags : [];

        if ($tag !== '' && ! in_array($tag, $tags, true)) {
            $tags[] = $tag;
            $conversation->update(['tags' => array_values($tags)]);
        }

        $this->newTag = '';
    }

    /**
     * Remove a tag from the selected conversation.
     */
    public function removeTag(string $tag): void
    {
        $this->requireOperator();
        $conversation = $this->requireSelectedConversation();
        $tags = array_values(array_filter(
            is_array($conversation->tags) ? $conversation->tags : [],
            fn (string $item): bool => $item !== $tag
        ));

        $conversation->update(['tags' => $tags]);
    }

    /**
     * Approve a pending sensitive/booking action.
     */
    public function approveAction(int $approvalId, ApprovalService $approvalService): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $user = $this->requireOperator();
        $business = $this->requireBusiness();

        $approval = $business->actionApprovals()->findOrFail($approvalId);

        try {
            $approvalService->approve($approval, $user);
        } catch (ApprovalAlreadyReviewedException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->statusMessage = 'Action approved and confirmed.';
    }

    /**
     * Reject a pending sensitive/booking action.
     */
    public function rejectAction(int $approvalId, ApprovalService $approvalService): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $user = $this->requireOperator();
        $business = $this->requireBusiness();

        $approval = $business->actionApprovals()->findOrFail($approvalId);

        try {
            $approvalService->reject($approval, $user, 'Declined from Team Inbox.');
        } catch (ApprovalAlreadyReviewedException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->statusMessage = 'Action rejected.';
    }

    public function render(MessageTemplateLibraryService $library): View
    {
        $business = Auth::user()?->currentBusiness();
        $term = trim($this->search);

        if ($business instanceof Business) {
            $library->ensureStarterTemplatesForBusiness($business);
        }

        $conversations = $business !== null
            ? $business->conversations()
                ->with(['contact', 'assignedUser', 'installedAgent'])
                ->when($this->filter === 'human', function ($query): void {
                    $query->whereIn('handling_mode', [
                        ConversationHandlingMode::Human->value,
                        ConversationHandlingMode::Paused->value,
                    ])->where('status', '!=', ConversationStatus::Resolved->value);
                })
                ->when($this->filter === 'ai', function ($query): void {
                    $query->where('handling_mode', ConversationHandlingMode::Ai->value)
                        ->where('status', '!=', ConversationStatus::Resolved->value);
                })
                ->when($this->filter === 'resolved', function ($query): void {
                    $query->where('status', ConversationStatus::Resolved->value);
                })
                ->when($this->filter === 'hot', function ($query): void {
                    $query->whereHas('contact', fn ($contact) => $contact->where('metadata->lead->temperature', LeadTemperature::Hot->value))
                        ->where('status', '!=', ConversationStatus::Resolved->value);
                })
                ->when($term !== '', function ($query) use ($term): void {
                    $like = "%{$term}%";
                    $query->where(function ($sub) use ($like): void {
                        $sub->where('last_message_preview', 'like', $like)
                            ->orWhereHas('contact', function ($contactQuery) use ($like): void {
                                $contactQuery->where('name', 'like', $like)
                                    ->orWhere('phone', 'like', $like);
                            });
                    });
                })
                ->latest('last_message_at')
                ->latest('id')
                ->get()
            : collect();

        $selected = ($business !== null && $this->selectedConversationId !== null)
            ? $business->conversations()
                ->with([
                    'contact',
                    'assignedUser',
                    'installedAgent',
                    'messages.senderUser',
                    'notes.author',
                    'escalations.user',
                    'approvals' => fn ($q) => $q->where('status', ApprovalStatus::Pending->value),
                ])
                ->find($this->selectedConversationId)
            : null;

        $pendingApprovals = $business !== null
            ? ActionApproval::query()
                ->where('business_id', $business->getKey())
                ->where('status', ApprovalStatus::Pending->value)
                ->with(['conversation.contact', 'appointment'])
                ->latest('id')
                ->get()
            : collect();

        $quickReplyTemplates = $business !== null
            ? $business->messageTemplates()
                ->where('is_active', true)
                ->where('category', MessageTemplateCategory::QuickReply->value)
                ->latest('id')
                ->get()
            : collect();

        $whatsAppTemplates = $business !== null
            ? $business->messageTemplates()
                ->where('is_active', true)
                ->where('category', MessageTemplateCategory::WhatsAppTemplate->value)
                ->latest('id')
                ->get()
            : collect();

        return view('livewire.inbox.team-inbox', [
            'conversations' => $conversations,
            'selected' => $selected,
            'pendingApprovals' => $pendingApprovals,
            'quickReplyTemplates' => $quickReplyTemplates,
            'whatsAppTemplates' => $whatsAppTemplates,
            'tracksLeads' => $business?->industry === LeadQualificationService::INDUSTRY,
        ]);
    }

    private function requireBusiness(): Business
    {
        $business = Auth::user()?->currentBusiness();

        if (! $business instanceof Business) {
            abort(403, 'Workspace access required.');
        }

        return $business;
    }

    private function requireSelectedConversation(): Conversation
    {
        $business = $this->requireBusiness();

        return $business->conversations()->findOrFail((int) $this->selectedConversationId);
    }

    private function requireOperator(): User
    {
        $user = Auth::user();
        $business = $this->requireBusiness();

        if ($user === null || ! $user->canOperateInboxFor($business)) {
            abort(403, 'Viewer role cannot modify conversations or approvals.');
        }

        return $user;
    }
}
