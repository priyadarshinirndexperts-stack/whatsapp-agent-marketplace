<?php

namespace App\Domains\AgentRuntime\Listeners;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\AgentRuntime\Services\CustomAgentEngine;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageDirection;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Inbox\Models\EscalationEvent;
use App\Domains\Inbox\Models\Message;
use App\Domains\Inbox\Services\LeadQualificationService;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Services\WorkspaceNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class HandleWhatsAppMessageReceived implements ShouldQueue
{
    /**
     * Longest one reply may take: several AI calls plus website tool calls. It overrides the worker's 60-second
     * default and stays below the queue's retry_after, so a slow reply is never cut off or started twice.
     */
    public int $timeout = 300;

    /** A reply is never retried: a second attempt could repeat a booking or send the customer two answers. */
    public int $tries = 1;

    /** @var array<int, string> */
    private const OPT_OUT_PHRASES = [
        'stop',
        'unsubscribe',
        'opt out',
        'opt-out',
        'stop messages',
        'cancel updates',
    ];

    /** @var array<int, string> */
    private const OPT_IN_PHRASES = [
        'start',
        'subscribe',
        'resume',
    ];

    /** @var array<int, string> */
    private const RESTART_PHRASES = [
        'restart',
        '/restart',
    ];

    public function __construct(
        private AgentOrchestrator $orchestrator,
        private WhatsAppCloudClient $whatsAppClient,
        private LeadQualificationService $leadQualification,
        private CustomAgentEngine $customAgents,
        private WebsiteIntegrationService $websiteIntegrations,
        private WorkspaceNotificationService $notifications,
    ) {}

    /**
     * Persist inbound WhatsApp messages in Team Inbox and route to the active AI agent when permitted.
     */
    public function handle(WhatsAppMessageReceived $event): void
    {
        $account = $event->whatsappAccount;

        if (! $account instanceof WhatsAppAccount || $account->status !== WhatsAppAccountStatus::Connected) {
            return;
        }

        $from = trim((string) ($event->message['from'] ?? ''));

        if ($from === '') {
            return;
        }

        $inboundWamid = isset($event->message['id']) && is_string($event->message['id']) && $event->message['id'] !== ''
            ? $event->message['id']
            : null;

        if ($inboundWamid !== null && Message::query()->where('wamid', $inboundWamid)->exists()) {
            return;
        }

        $messageType = (string) ($event->message['type'] ?? 'text');
        $body = $messageType === 'text'
            ? trim((string) data_get($event->message, 'text.body', ''))
            : "[{$messageType} message received]";

        if ($body === '') {
            return;
        }

        $contactName = data_get($event->contact, 'profile.name');
        $contact = Contact::query()->firstOrNew([
            'business_id' => $account->business_id,
            'wa_id' => $from,
        ]);

        $contact->phone = '+'.ltrim($from, '+');
        if (is_string($contactName) && $contactName !== '') {
            $contact->name = $contactName;
        }
        $contact->last_inbound_at = now();
        $contact->save();

        $existingConversation = Conversation::query()
            ->where('business_id', $account->business_id)
            ->where('contact_id', $contact->getKey())
            ->where('status', '!=', ConversationStatus::Resolved->value)
            ->latest('id')
            ->first();

        $agent = $this->answeringAgent($account, $existingConversation);

        $conversation = $existingConversation ?? Conversation::query()->create([
            'business_id' => $account->business_id,
            'whatsapp_account_id' => $account->getKey(),
            'installed_agent_id' => $agent?->getKey(),
            'contact_id' => $contact->getKey(),
            'handling_mode' => ConversationHandlingMode::Ai,
            'status' => ConversationStatus::Open,
        ]);

        Message::query()->create([
            'conversation_id' => $conversation->getKey(),
            'wamid' => $inboundWamid,
            'direction' => MessageDirection::Inbound,
            'sender_type' => MessageSenderType::Contact,
            'type' => $messageType,
            'body' => $body,
            'payload' => $event->message,
            'delivery_status' => 'received',
        ]);

        $conversation->update([
            'installed_agent_id' => $agent?->getKey() ?? $conversation->installed_agent_id,
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($body, 140),
        ]);

        $normalized = Str::lower(trim($body));

        if ($messageType === 'text' && in_array($normalized, self::OPT_OUT_PHRASES, true)) {
            $this->handleOptOut($contact, $conversation, $account, $from);

            return;
        }

        if ($contact->isOptedOut()) {
            if ($messageType === 'text' && in_array($normalized, self::OPT_IN_PHRASES, true)) {
                $contact->update([
                    'opt_in_status' => 'opted_in',
                    'opted_out_at' => null,
                ]);
            } else {
                return;
            }
        }

        if ($messageType !== 'text') {
            $this->handoverMediaToStaff($conversation, $messageType);

            return;
        }

        $rateLimitKey = "wa-inbound:{$account->getKey()}:{$from}";

        if (RateLimiter::tooManyAttempts($rateLimitKey, 12)) {
            Log::warning('Rate limit exceeded for inbound WhatsApp contact', [
                'whatsapp_account_id' => $account->getKey(),
                'from' => $from,
            ]);

            return;
        }

        RateLimiter::hit($rateLimitKey, 60);

        if (in_array($normalized, self::RESTART_PHRASES, true)) {
            if (! $agent instanceof InstalledAgent) {
                return;
            }

            $this->handleRestart(
                agent: $agent,
                account: $account,
                contact: $contact,
                conversation: $conversation,
                hadExistingConversation: $existingConversation instanceof Conversation,
                from: $from,
            );

            return;
        }

        if ($conversation->handling_mode !== ConversationHandlingMode::Ai || ! $agent instanceof InstalledAgent) {
            return;
        }

        $history = $conversation->messages()
            ->reorder('id', 'desc')
            ->limit(max(1, (int) config('ai.memory_messages', 50)) + 1)
            ->get()
            ->reverse()
            ->slice(0, -1)
            ->filter(fn (Message $msg): bool => in_array($msg->sender_type, [MessageSenderType::Contact, MessageSenderType::Ai, MessageSenderType::Human], true))
            ->map(fn (Message $msg): array => [
                'role' => $msg->sender_type === MessageSenderType::Contact ? 'user' : 'assistant',
                'content' => $msg->body,
            ])
            ->values()
            ->all();

        $history = $this->withinMemorySize($history);

        $turn = $agent->isCustom()
            ? $this->customAgents->handleTurn(
                agent: $agent,
                sessionId: "conv:{$conversation->getKey()}",
                userMessage: $body,
                history: $history,
                contactPhone: $contact->phone,
                conversationId: $conversation->getKey(),
            )
            : $this->orchestrator->handleTurn(
                agent: $agent,
                sessionId: "conv:{$conversation->getKey()}",
                userMessage: $body,
                history: $history,
                contactPhone: $contact->phone,
                conversationId: $conversation->getKey(),
                knownLeadDetails: $this->leadQualification->detailsFor($contact),
            );

        $replyText = $turn->replyText;

        if ($turn->leadDetails !== [] && $this->leadQualification->isEnabledFor($agent)) {
            $replyText = $this->recordLeadProgress($agent, $contact, $conversation, $turn->leadDetails, $turn->escalated, $replyText);
        }

        if ($turn->escalated) {
            $previousMode = $conversation->handling_mode->value;
            $conversation->update([
                'handling_mode' => ConversationHandlingMode::Human,
                'status' => ConversationStatus::Pending,
            ]);

            EscalationEvent::query()->create([
                'conversation_id' => $conversation->getKey(),
                'triggered_by' => 'ai',
                'from_mode' => $previousMode,
                'to_mode' => ConversationHandlingMode::Human->value,
                'reason' => 'AI escalated the conversation under the safety or human-request rules.',
            ]);

            if ($account->business !== null) {
                $customerLabel = $this->customerLabel($contact);
                $this->notifications->notifyInboxOperators(
                    business: $account->business,
                    category: 'ai_handover',
                    title: "AI handover: {$customerLabel}",
                    body: "{$agent->name} handed this chat to your team. Customer said: \"".Str::limit($body, 100).'"',
                    url: route('inbox.index', ['conversation' => $conversation->getKey()]),
                    severity: 'urgent',
                );
            }
        }

        $deliveryStatus = $this->deliverAiReply($account, $agent, $conversation, $from, $replyText);

        Log::info('Agent replied to inbound WhatsApp message', [
            'installed_agent_id' => $agent->getKey(),
            'conversation_id' => $conversation->getKey(),
            'to' => $from,
            'delivery_status' => $deliveryStatus,
            'task_run_id' => $turn->taskRunId,
            'task_status' => $turn->taskStatus->value,
        ]);
    }

    /**
     * Close the current conversation state and start a fresh AI conversation from the beginning.
     */
    private function handleRestart(
        InstalledAgent $agent,
        WhatsAppAccount $account,
        Contact $contact,
        Conversation $conversation,
        bool $hadExistingConversation,
        string $from,
    ): void {
        AgentTaskRun::query()
            ->where('session_id', "conv:{$conversation->getKey()}")
            ->where('status', TaskRunStatus::InProgress->value)
            ->update([
                'status' => TaskRunStatus::Failed->value,
                'outcome_summary' => 'Conversation restarted by customer.',
            ]);

        $this->clearRememberedState($agent, $contact);

        $targetConversation = $conversation;

        if ($hadExistingConversation) {
            $conversation->update([
                'status' => ConversationStatus::Resolved,
            ]);

            $targetConversation = Conversation::query()->create([
                'business_id' => $account->business_id,
                'whatsapp_account_id' => $account->getKey(),
                'installed_agent_id' => $agent->getKey(),
                'contact_id' => $contact->getKey(),
                'handling_mode' => ConversationHandlingMode::Ai,
                'status' => ConversationStatus::Open,
            ]);
        } elseif (
            $conversation->handling_mode !== ConversationHandlingMode::Ai
            || $conversation->status !== ConversationStatus::Open
            || $conversation->installed_agent_id !== $agent->getKey()
        ) {
            $conversation->update([
                'installed_agent_id' => $agent->getKey(),
                'handling_mode' => ConversationHandlingMode::Ai,
                'status' => ConversationStatus::Open,
            ]);
        }

        $agent->loadMissing('business');
        $businessName = trim((string) ($agent->business?->name ?? ''));
        $greeting = $businessName !== ''
            ? "Conversation restarted. Welcome to {$businessName}! How can I help you today?"
            : 'Conversation restarted. Hello! How can I help you today?';

        $deliveryStatus = $this->deliverAiReply($account, $agent, $targetConversation, $from, $greeting);

        Log::info('Conversation restarted by inbound WhatsApp command', [
            'installed_agent_id' => $agent->getKey(),
            'previous_conversation_id' => $conversation->getKey(),
            'conversation_id' => $targetConversation->getKey(),
            'to' => $from,
            'delivery_status' => $deliveryStatus,
        ]);
    }

    /**
     * Clear remembered agent facts and lead progress on the contact so a restarted chat begins fresh.
     */
    private function clearRememberedState(InstalledAgent $agent, Contact $contact): void
    {
        $metadata = is_array($contact->metadata) ? $contact->metadata : [];
        $changed = false;

        if (isset($metadata['agent_memory'][$agent->getKey()])) {
            unset($metadata['agent_memory'][$agent->getKey()]);

            if ($metadata['agent_memory'] === []) {
                unset($metadata['agent_memory']);
            }

            $changed = true;
        }

        if ($this->leadQualification->isEnabledFor($agent) && (isset($metadata['lead']) || isset($metadata['crm_stage']))) {
            unset($metadata['lead']);

            if (in_array($metadata['crm_stage'] ?? null, ['qualified', 'hot'], true)) {
                $metadata['crm_stage'] = 'new';
            }

            $changed = true;
        }

        if ($changed) {
            $contact->update(['metadata' => $metadata]);
        }
    }

    /**
     * Send an AI text reply over WhatsApp and persist it in the conversation thread.
     */
    private function deliverAiReply(
        WhatsAppAccount $account,
        InstalledAgent $agent,
        Conversation $conversation,
        string $to,
        string $replyText,
    ): string {
        $outboundWamid = null;
        $deliveryStatus = 'sent';

        try {
            $apiResponse = $this->whatsAppClient->sendTextMessage($account, $to, $replyText);
            $outboundWamid = data_get($apiResponse, 'messages.0.id');
        } catch (Throwable $exception) {
            $deliveryStatus = 'failed';
            Log::error('Failed delivering AI WhatsApp reply', [
                'installed_agent_id' => $agent->getKey(),
                'conversation_id' => $conversation->getKey(),
                'to' => $to,
                'error' => $exception->getMessage(),
            ]);
        }

        Message::query()->create([
            'conversation_id' => $conversation->getKey(),
            'wamid' => is_string($outboundWamid) && $outboundWamid !== '' ? $outboundWamid : null,
            'direction' => MessageDirection::Outbound,
            'sender_type' => MessageSenderType::Ai,
            'type' => 'text',
            'body' => $replyText,
            'delivery_status' => $deliveryStatus,
        ]);

        $conversation->update([
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($replyText, 140),
        ]);

        if ($deliveryStatus === 'failed' && $account->business !== null) {
            $this->notifications->notifyInboxOperators(
                business: $account->business,
                category: 'delivery_failed',
                title: 'WhatsApp reply failed to send',
                body: "Could not deliver reply to {$to}. Open Team Inbox to retry.",
                url: route('inbox.index', ['conversation' => $conversation->getKey()]),
                severity: 'warning',
            );
        }

        return $deliveryStatus;
    }

    /**
     * Drop the oldest messages until the remembered conversation fits the size limit.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    private function withinMemorySize(array $history): array
    {
        $remaining = max(1000, (int) config('ai.memory_characters', 24000));
        $kept = [];

        foreach (array_reverse($history) as $message) {
            $remaining -= mb_strlen($message['content']);

            if ($remaining < 0) {
                break;
            }

            $kept[] = $message;
        }

        return array_reverse($kept);
    }

    /**
     * Save real estate lead details, note newly qualified leads, and hand hot leads to a property advisor.
     *
     * Returns the reply to send, which tells the customer an advisor will follow up when a hot lead is handed over.
     *
     * @param  array<string, string>  $leadDetails
     */
    private function recordLeadProgress(
        InstalledAgent $agent,
        Contact $contact,
        Conversation $conversation,
        array $leadDetails,
        bool $alreadyEscalated,
        string $replyText,
    ): string {
        $outcome = $this->leadQualification->saveToContact($contact, $leadDetails);
        $summary = $this->leadQualification->summary($leadDetails);

        if ($outcome['became_qualified']) {
            ConversationNote::query()->create([
                'conversation_id' => $conversation->getKey(),
                'user_id' => null,
                'body' => "{$outcome['temperature']->label()}: {$summary}",
            ]);

            $this->websiteIntegrations->dispatchEvent($agent->business, 'lead.qualified', [
                'contact_id' => $contact->getKey(),
                'conversation_id' => $conversation->getKey(),
                'name' => $contact->name,
                'phone' => $contact->phone,
                'temperature' => $outcome['temperature']->value,
                'lead' => $leadDetails,
            ]);
        }

        if (! $outcome['became_hot']
            || $alreadyEscalated
            || ! $this->leadQualification->handsOverHotLeads($agent)
            || $conversation->fresh()?->handling_mode !== ConversationHandlingMode::Ai) {
            if ($outcome['became_hot'] && $agent->business !== null) {
                $customerLabel = $this->customerLabel($contact);
                $this->notifications->notifyInboxOperators(
                    business: $agent->business,
                    category: 'hot_lead',
                    title: "Hot lead qualified: {$customerLabel}",
                    body: $summary,
                    url: route('inbox.index', ['conversation' => $conversation->getKey()]),
                    severity: 'urgent',
                );
            }

            return $replyText;
        }

        $advisor = (string) data_get($agent->config, 'escalation_rules.escalation_contact', 'our property advisor');

        $conversation->update([
            'handling_mode' => ConversationHandlingMode::Human,
            'status' => ConversationStatus::Pending,
        ]);

        EscalationEvent::query()->create([
            'conversation_id' => $conversation->getKey(),
            'triggered_by' => 'ai',
            'from_mode' => ConversationHandlingMode::Ai->value,
            'to_mode' => ConversationHandlingMode::Human->value,
            'reason' => "Hot lead handed to {$advisor}: {$summary}",
        ]);

        ConversationNote::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => null,
            'body' => "Hot lead ready for an advisor. {$summary}. Please follow up soon.",
        ]);

        if ($agent->business !== null) {
            $customerLabel = $this->customerLabel($contact);
            $this->notifications->notifyInboxOperators(
                business: $agent->business,
                category: 'ai_handover',
                title: "Hot lead handed over: {$customerLabel}",
                body: $summary,
                url: route('inbox.index', ['conversation' => $conversation->getKey()]),
                severity: 'urgent',
            );
        }

        return trim($replyText)."\n\nThank you! I have shared your requirements with {$advisor}, who will contact you shortly.";
    }

    /**
     * Record customer opt-out, pause AI, and send at most one acknowledgement.
     */
    private function handleOptOut(
        Contact $contact,
        Conversation $conversation,
        WhatsAppAccount $account,
        string $from,
    ): void {
        $wasAlreadyOptedOut = $contact->isOptedOut();
        $previousMode = $conversation->handling_mode->value;

        $contact->update([
            'opt_in_status' => 'opted_out',
            'opted_out_at' => now(),
        ]);

        $conversation->update([
            'handling_mode' => ConversationHandlingMode::Paused,
            'status' => ConversationStatus::Resolved,
        ]);

        EscalationEvent::query()->create([
            'conversation_id' => $conversation->getKey(),
            'triggered_by' => 'system',
            'from_mode' => $previousMode,
            'to_mode' => ConversationHandlingMode::Paused->value,
            'reason' => 'Customer opted out via STOP/unsubscribe keyword.',
        ]);

        if (! $wasAlreadyOptedOut) {
            $ackText = 'You have been unsubscribed from automated WhatsApp messages. Reply START anytime if you wish to resume.';
            $response = $this->whatsAppClient->sendTextMessage($account, $from, $ackText);
            $outboundWamid = data_get($response, 'messages.0.id');

            Message::query()->create([
                'conversation_id' => $conversation->getKey(),
                'wamid' => is_string($outboundWamid) && $outboundWamid !== '' ? $outboundWamid : null,
                'direction' => MessageDirection::Outbound,
                'sender_type' => MessageSenderType::System,
                'type' => 'text',
                'body' => $ackText,
                'delivery_status' => 'sent',
            ]);
        }
    }

    /**
     * The reply could not be finished (it crashed or ran out of time). Nothing is retried, so a person takes over
     * instead of the customer waiting for an answer that will never come.
     */
    public function failed(WhatsAppMessageReceived $event, Throwable $exception): void
    {
        $account = $event->whatsappAccount;
        $from = trim((string) ($event->message['from'] ?? ''));

        Log::error('Agent reply to inbound WhatsApp message failed', [
            'whatsapp_account_id' => $account?->getKey(),
            'message_id' => $event->message['id'] ?? null,
            'error' => $exception->getMessage(),
        ]);

        if (! $account instanceof WhatsAppAccount || $from === '') {
            return;
        }

        $conversation = Conversation::query()
            ->where('business_id', $account->business_id)
            ->whereHas('contact', fn ($query) => $query->where('wa_id', $from))
            ->where('status', '!=', ConversationStatus::Resolved->value)
            ->latest('id')
            ->first();

        if ($conversation instanceof Conversation) {
            $this->handOverToStaff(
                $conversation,
                'The agent could not finish its reply (it failed or took too long).',
                'Agent reply failed',
                'The agent could not answer the latest message. Please reply to the customer and check any booking it was working on.',
            );
        }
    }

    /**
     * The agent that answers this number: the conversation's own agent while it is still active here, otherwise the
     * number's active agent. A conversation is never silently taken over by an agent activated later.
     */
    private function answeringAgent(WhatsAppAccount $account, ?Conversation $conversation): ?InstalledAgent
    {
        $activeAgents = InstalledAgent::query()
            ->where('whatsapp_account_id', $account->getKey())
            ->where('status', InstalledAgentStatus::Active->value)
            ->latest('id')
            ->get();

        return $activeAgents->firstWhere('id', $conversation?->installed_agent_id) ?? $activeAgents->first();
    }

    /**
     * Route non-text media attachments (audio, images, documents) to human staff review.
     */
    private function handoverMediaToStaff(Conversation $conversation, string $messageType): void
    {
        $this->handOverToStaff(
            $conversation,
            "Customer sent {$messageType} attachment requiring staff review.",
            'Staff review needed',
            "Customer sent a {$messageType} attachment in WhatsApp.",
        );
    }

    /**
     * Move an AI-handled conversation to the team, record why, and alert the inbox.
     */
    private function handOverToStaff(Conversation $conversation, string $reason, string $title, string $body): void
    {
        if ($conversation->handling_mode !== ConversationHandlingMode::Ai) {
            return;
        }

        $previousMode = $conversation->handling_mode->value;

        $conversation->update([
            'handling_mode' => ConversationHandlingMode::Human,
            'status' => ConversationStatus::Pending,
        ]);

        EscalationEvent::query()->create([
            'conversation_id' => $conversation->getKey(),
            'triggered_by' => 'system',
            'from_mode' => $previousMode,
            'to_mode' => ConversationHandlingMode::Human->value,
            'reason' => $reason,
        ]);

        $conversation->loadMissing(['business', 'contact']);

        if ($conversation->business !== null) {
            $customerLabel = $conversation->contact instanceof Contact
                ? $this->customerLabel($conversation->contact)
                : 'Customer';

            $this->notifications->notifyInboxOperators(
                business: $conversation->business,
                category: 'ai_handover',
                title: "{$title}: {$customerLabel}",
                body: $body,
                url: route('inbox.index', ['conversation' => $conversation->getKey()]),
                severity: 'urgent',
            );
        }
    }

    /**
     * Format a readable label for a WhatsApp contact in notifications.
     */
    private function customerLabel(Contact $contact): string
    {
        $name = trim((string) ($contact->name ?? ''));

        return $name !== '' ? "{$name} ({$contact->phone})" : $contact->phone;
    }
}
