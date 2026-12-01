<?php

namespace App\Domains\Inbox\Services;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageDirection;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\EscalationEvent;
use App\Domains\Inbox\Models\Message;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class HandoverService
{
    public function __construct(private WhatsAppCloudClient $whatsAppClient) {}

    /**
     * Transfer a conversation to human handling and pause automated AI replies.
     */
    public function takeOver(Conversation $conversation, User $staff, string $reason = 'Staff took over conversation'): void
    {
        DB::transaction(function () use ($conversation, $staff, $reason): void {
            $previousMode = $conversation->handling_mode->value;

            $conversation->update([
                'handling_mode' => ConversationHandlingMode::Human,
                'assigned_user_id' => $conversation->assigned_user_id ?? $staff->getKey(),
                'status' => ConversationStatus::Open,
            ]);

            if ($previousMode !== ConversationHandlingMode::Human->value) {
                EscalationEvent::query()->create([
                    'conversation_id' => $conversation->getKey(),
                    'triggered_by' => 'human',
                    'user_id' => $staff->getKey(),
                    'from_mode' => $previousMode,
                    'to_mode' => ConversationHandlingMode::Human->value,
                    'reason' => $reason,
                ]);
            }
        });
    }

    /**
     * Pause AI replies without assigning to a specific human yet.
     */
    public function pauseAi(Conversation $conversation, User $staff, string $reason = 'AI paused by staff'): void
    {
        DB::transaction(function () use ($conversation, $staff, $reason): void {
            $previousMode = $conversation->handling_mode->value;

            $conversation->update([
                'handling_mode' => ConversationHandlingMode::Paused,
            ]);

            EscalationEvent::query()->create([
                'conversation_id' => $conversation->getKey(),
                'triggered_by' => 'human',
                'user_id' => $staff->getKey(),
                'from_mode' => $previousMode,
                'to_mode' => ConversationHandlingMode::Paused->value,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Return a conversation back to the automated AI agent.
     */
    public function returnToAi(Conversation $conversation, User $staff, string $reason = 'Returned conversation to AI agent'): void
    {
        DB::transaction(function () use ($conversation, $staff, $reason): void {
            $previousMode = $conversation->handling_mode->value;

            $conversation->update([
                'handling_mode' => ConversationHandlingMode::Ai,
                'status' => ConversationStatus::Open,
            ]);

            if ($previousMode !== ConversationHandlingMode::Ai->value) {
                EscalationEvent::query()->create([
                    'conversation_id' => $conversation->getKey(),
                    'triggered_by' => 'human',
                    'user_id' => $staff->getKey(),
                    'from_mode' => $previousMode,
                    'to_mode' => ConversationHandlingMode::Ai->value,
                    'reason' => $reason,
                ]);
            }
        });
    }

    /**
     * Send a manual staff reply while enforcing opt-out and 24-hour WhatsApp window rules.
     */
    public function sendHumanReply(Conversation $conversation, User $staff, string $body): Message
    {
        return $this->dispatchHumanOutbound(
            conversation: $conversation,
            staff: $staff,
            type: 'text',
            body: $body,
            requireOpenWindow: true,
            senderCall: fn (WhatsAppAccount $account, string $phone): array => $this->whatsAppClient->sendTextMessage($account, $phone, $body),
        );
    }

    /**
     * Send a pre-approved Meta WhatsApp template message (allowed outside the 24-hour window unless opted out).
     *
     * @param  array<int, string>  $bodyParams
     */
    public function sendHumanTemplate(
        Conversation $conversation,
        User $staff,
        string $templateName,
        string $languageCode = 'en_US',
        array $bodyParams = [],
    ): Message {
        $cleanName = trim($templateName);
        $cleanLang = trim($languageCode) ?: 'en_US';
        $cleanParams = array_values(array_filter(array_map('trim', $bodyParams), fn (string $value): bool => $value !== ''));

        $components = $cleanParams !== []
            ? [
                [
                    'type' => 'body',
                    'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $cleanParams),
                ],
            ]
            : [];

        $preview = "[Template: {$cleanName}]".($cleanParams !== [] ? ' '.implode(' ', $cleanParams) : '');

        return $this->dispatchHumanOutbound(
            conversation: $conversation,
            staff: $staff,
            type: 'template',
            body: $preview,
            requireOpenWindow: false,
            senderCall: fn (WhatsAppAccount $account, string $phone): array => $this->whatsAppClient->sendTemplateMessage(
                account: $account,
                recipientPhone: $phone,
                templateName: $cleanName,
                languageCode: $cleanLang,
                components: $components,
            ),
        );
    }

    /**
     * Execute compliant outbound staff messaging with shared opt-out, 24h window, and logging guards.
     *
     * @param  callable(WhatsAppAccount, string): array<string, mixed>  $senderCall
     */
    private function dispatchHumanOutbound(
        Conversation $conversation,
        User $staff,
        string $type,
        string $body,
        bool $requireOpenWindow,
        callable $senderCall,
    ): Message {
        $conversation->loadMissing(['contact', 'whatsappAccount']);

        if ($conversation->handling_mode === ConversationHandlingMode::Ai) {
            $this->takeOver($conversation, $staff, 'Staff replied manually');
        }

        $wamid = null;
        $deliveryStatus = 'local_only';
        $account = $conversation->resolveWhatsAppAccount();
        $contact = $conversation->contact;

        if ($contact !== null && $contact->isOptedOut()) {
            $deliveryStatus = 'blocked_opted_out';
        } elseif (
            $account instanceof WhatsAppAccount
            && $account->status === WhatsAppAccountStatus::Connected
            && $contact !== null
        ) {
            if ($requireOpenWindow && ! $contact->isWithinMessagingWindow()) {
                $deliveryStatus = 'blocked_window_closed';
            } else {
                try {
                    $response = $senderCall($account, $contact->phone);
                    $wamid = data_get($response, 'messages.0.id');
                    $deliveryStatus = 'sent';
                } catch (Throwable $exception) {
                    Log::warning('Human outbound message could not be dispatched to Meta WhatsApp API', [
                        'conversation_id' => $conversation->getKey(),
                        'type' => $type,
                        'error' => $exception->getMessage(),
                    ]);
                    $deliveryStatus = 'failed';
                }
            }
        }

        $message = Message::query()->create([
            'conversation_id' => $conversation->getKey(),
            'wamid' => is_string($wamid) && $wamid !== '' ? $wamid : null,
            'direction' => MessageDirection::Outbound,
            'sender_type' => MessageSenderType::Human,
            'sender_user_id' => $staff->getKey(),
            'type' => $type,
            'body' => $body,
            'delivery_status' => $deliveryStatus,
        ]);

        $conversation->update([
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($body, 140),
        ]);

        return $message;
    }
}
