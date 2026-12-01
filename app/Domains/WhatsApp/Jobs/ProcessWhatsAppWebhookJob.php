<?php

namespace App\Domains\WhatsApp\Jobs;

use App\Domains\WhatsApp\Enums\WebhookEventStatus;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Events\WhatsAppMessageStatusUpdated;
use App\Domains\WhatsApp\Events\WhatsAppTemplateStatusUpdated;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessWhatsAppWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public WhatsAppWebhookEvent $webhookEvent)
    {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $payload = $this->webhookEvent->payload;
        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : [];

        $eventAccount = $this->webhookEvent->whatsappAccount;
        $firstAccount = null;
        $handledAnyChange = false;

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];

            foreach ($changes as $change) {
                if (is_array($change) && ($change['field'] ?? null) === 'message_template_status_update') {
                    $handledAnyChange = true;

                    WhatsAppTemplateStatusUpdated::dispatch(
                        (string) ($entry['id'] ?? ''),
                        is_array($change['value'] ?? null) ? $change['value'] : []
                    );

                    continue;
                }

                if (!is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $handledAnyChange = true;
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $metadata = is_array($value['metadata'] ?? null) ? $value['metadata'] : [];

                $account = $this->resolveAccount($metadata, $eventAccount);
                $firstAccount ??= $account;

                $contactsByWaId = $this->indexContactsByWaId(
                    is_array($value['contacts'] ?? null) ? $value['contacts'] : []
                );

                foreach ($value['messages'] ?? [] as $message) {
                    if (!is_array($message)) {
                        continue;
                    }

                    $from = (string) ($message['from'] ?? '');
                    $contact = $contactsByWaId[$from] ?? null;

                    Log::info('WhatsApp inbound message processed', [
                        'event_id' => $this->webhookEvent->getKey(),
                        'from' => $from,
                        'type' => $message['type'] ?? null,
                        'message_id' => $message['id'] ?? null,
                    ]);

                    WhatsAppMessageReceived::dispatch(
                        $this->webhookEvent,
                        $account,
                        $message,
                        $contact,
                        $metadata
                    );
                }

                foreach ($value['statuses'] ?? [] as $status) {
                    if (!is_array($status)) {
                        continue;
                    }

                    Log::info('WhatsApp message status processed', [
                        'event_id' => $this->webhookEvent->getKey(),
                        'message_id' => $status['id'] ?? null,
                        'status' => $status['status'] ?? null,
                    ]);

                    WhatsAppMessageStatusUpdated::dispatch(
                        $this->webhookEvent,
                        $account,
                        $status,
                        $metadata
                    );
                }
            }
        }

        $this->webhookEvent->update([
            'whatsapp_account_id' => $this->webhookEvent->whatsapp_account_id ?? $firstAccount?->getKey(),
            'status' => $handledAnyChange ? WebhookEventStatus::Processed : WebhookEventStatus::Ignored,
            'processed_at' => now(),
            'error_message' => null,
        ]);
    }

    /**
     * Find the account for one change. Meta can batch several phone numbers into one delivery, so each change is
     * matched on its own number; an unknown number must never fall back to another workspace's account.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function resolveAccount(array $metadata, ?WhatsAppAccount $eventAccount): ?WhatsAppAccount
    {
        $phoneNumberId = (string) ($metadata['phone_number_id'] ?? '');

        if ($phoneNumberId === '') {
            return $eventAccount;
        }

        return WhatsAppAccount::query()->where('phone_number_id', $phoneNumberId)->first();
    }

    /**
     * Handle a job failure.
     */
    public function failed(?Throwable $exception): void
    {
        $this->webhookEvent->update([
            'status' => WebhookEventStatus::Failed,
            'error_message' => $exception?->getMessage(),
        ]);
    }

    /**
     * Index WhatsApp contact objects by their wa_id for fast lookup.
     *
     * @param  array<int, mixed>  $contacts
     * @return array<string, array<string, mixed>>
     */
    private function indexContactsByWaId(array $contacts): array
    {
        $indexed = [];

        foreach ($contacts as $contact) {
            if (!is_array($contact)) {
                continue;
            }

            $waId = $contact['wa_id'] ?? null;

            if (is_string($waId) && $waId !== '') {
                $indexed[$waId] = $contact;
            }
        }

        return $indexed;
    }
}
