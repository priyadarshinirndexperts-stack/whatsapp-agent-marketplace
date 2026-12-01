<?php

namespace App\Domains\Integrations\Http\Controllers;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageDirection;
use App\Domains\Inbox\Enums\MessageSenderType;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\Message;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class WebsiteLeadController
{
    /**
     * Receive a lead/form submission from an authenticated client website.
     */
    public function store(
        Request $request,
        WebsiteIntegrationService $integrationService,
        WhatsAppCloudClient $whatsAppClient,
    ): JsonResponse {
        $business = $integrationService->resolveBusinessFromBearer($request->bearerToken());

        if ($business === null) {
            return response()->json(['message' => 'Invalid or revoked workspace API key.'], 401);
        }

        $rateKey = "web-leads-biz:{$business->getKey()}";

        if (RateLimiter::tooManyAttempts($rateKey, 60)) {
            return response()->json(['message' => 'Website lead rate limit exceeded.'], 429);
        }

        RateLimiter::hit($rateKey, 60);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:25'],
            'email' => ['nullable', 'email', 'max:180'],
            'service' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'source_url' => ['nullable', 'url', 'max:255'],
            'consent' => ['sometimes', 'boolean'],
            'external_ref' => ['nullable', 'string', 'max:120'],
        ]);

        $digits = preg_replace('/[^\d]/', '', $validated['phone']) ?? '';

        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return response()->json(['message' => 'Provide a valid phone number in international format.'], 422);
        }

        $externalRef = trim((string) ($validated['external_ref'] ?? ''));

        if ($externalRef !== '') {
            $dedupKey = "web-lead-dedup:{$business->getKey()}:".sha1($externalRef);

            if (! Cache::add($dedupKey, true, now()->addHours(24))) {
                return response()->json(['status' => 'duplicate', 'external_ref' => $externalRef], 200);
            }
        }

        $connectedAccount = $business->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected->value)
            ->latest('id')
            ->first();

        // Only an agent that is live may own the lead; paused, draft and testing agents never answer customers.
        $activeAgent = $business->installedAgents()
            ->where('status', InstalledAgentStatus::Active->value)
            ->when($connectedAccount instanceof WhatsAppAccount, fn ($query) => $query->where('whatsapp_account_id', $connectedAccount->getKey()))
            ->latest('id')
            ->first();

        $consent = (bool) ($validated['consent'] ?? false);

        [$contact, $conversation] = DB::transaction(function () use ($business, $digits, $validated, $consent, $connectedAccount, $activeAgent, $externalRef): array {
            $contact = Contact::query()->firstOrNew([
                'business_id' => $business->getKey(),
                'wa_id' => $digits,
            ]);

            $contact->phone = '+'.$digits;
            $contact->name = $validated['name'];

            if (! $contact->exists) {
                $contact->opt_in_status = $consent ? 'opted_in' : 'unknown';
            }

            $metadata = is_array($contact->metadata) ? $contact->metadata : [];
            $metadata['source'] = 'website_form';
            $metadata['crm_stage'] = $metadata['crm_stage'] ?? 'new';

            if (! empty($validated['email'])) {
                $metadata['email'] = $validated['email'];
            }
            if (! empty($validated['source_url'])) {
                $metadata['source_url'] = $validated['source_url'];
            }
            if (! empty($validated['service'])) {
                $metadata['requested_service'] = $validated['service'];
            }
            if ($externalRef !== '') {
                $metadata['external_ref'] = $externalRef;
            }
            if ($consent) {
                $metadata['consent_at'] = now()->toIso8601String();
            }

            $contact->metadata = $metadata;
            $contact->save();

            $conversation = Conversation::query()
                ->where('business_id', $business->getKey())
                ->where('contact_id', $contact->getKey())
                ->where('status', '!=', ConversationStatus::Resolved->value)
                ->latest('id')
                ->first();

            if (! $conversation instanceof Conversation) {
                $conversation = Conversation::query()->create([
                    'business_id' => $business->getKey(),
                    'whatsapp_account_id' => $connectedAccount?->getKey(),
                    'installed_agent_id' => $activeAgent?->getKey(),
                    'contact_id' => $contact->getKey(),
                    'handling_mode' => ConversationHandlingMode::Ai,
                    'status' => ConversationStatus::Open,
                    'tags' => ['website-lead'],
                ]);
            }

            $summaryParts = array_filter([
                "Website lead from {$validated['name']}",
                ! empty($validated['service']) ? "Service: {$validated['service']}" : null,
                ! empty($validated['email']) ? "Email: {$validated['email']}" : null,
                ! empty($validated['notes']) ? "Notes: {$validated['notes']}" : null,
            ]);
            $summary = implode(' | ', $summaryParts);

            Message::query()->create([
                'conversation_id' => $conversation->getKey(),
                'direction' => MessageDirection::Inbound,
                'sender_type' => MessageSenderType::System,
                'type' => 'text',
                'body' => $summary,
                'payload' => ['source' => 'website_form', 'source_url' => $validated['source_url'] ?? null],
                'delivery_status' => 'received',
            ]);

            $conversation->update([
                'last_message_at' => now(),
                'last_message_preview' => Str::limit($summary, 140),
            ]);

            return [$contact, $conversation];
        });

        $whatsappTemplateSent = false;
        $websiteConfig = $business->businessIntegrations()
            ->where('provider', WebsiteIntegrationService::PROVIDER_WEBSITE_API)
            ->first();
        $autoSendTemplate = (bool) data_get($websiteConfig?->settings, 'auto_send_template', false);
        $templateName = trim((string) data_get($websiteConfig?->settings, 'template_name', ''));
        $templateLanguage = trim((string) data_get($websiteConfig?->settings, 'template_language', 'en_US')) ?: 'en_US';
        $phoneCooldownKey = "web-lead-wa:{$business->getKey()}:{$digits}";

        if ($consent
            && $autoSendTemplate
            && $templateName !== ''
            && ! $contact->isOptedOut()
            && $connectedAccount instanceof WhatsAppAccount
            && ! RateLimiter::tooManyAttempts($phoneCooldownKey, 1)) {
            try {
                $response = $whatsAppClient->sendTemplateMessage(
                    account: $connectedAccount,
                    recipientPhone: $contact->phone,
                    templateName: $templateName,
                    languageCode: $templateLanguage,
                );
                RateLimiter::hit($phoneCooldownKey, 86400);
                $whatsappTemplateSent = true;

                Message::query()->create([
                    'conversation_id' => $conversation->getKey(),
                    'wamid' => data_get($response, 'messages.0.id'),
                    'direction' => MessageDirection::Outbound,
                    'sender_type' => MessageSenderType::System,
                    'type' => 'template',
                    'body' => "[Template: {$templateName}]",
                    'delivery_status' => 'sent',
                ]);
            } catch (Throwable $exception) {
                Log::warning('Failed sending website lead WhatsApp template greeting', [
                    'business_id' => $business->getKey(),
                    'contact_id' => $contact->getKey(),
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $integrationService->dispatchEvent($business, 'lead.captured', [
            'contact_id' => $contact->getKey(),
            'conversation_id' => $conversation->getKey(),
            'name' => $contact->name,
            'phone' => $contact->phone,
            'email' => $validated['email'] ?? null,
            'service' => $validated['service'] ?? null,
            'source' => 'website_form',
            'whatsapp_template_sent' => $whatsappTemplateSent,
        ]);

        return response()->json([
            'status' => 'created',
            'contact_id' => $contact->getKey(),
            'conversation_id' => $conversation->getKey(),
            'whatsapp_template_sent' => $whatsappTemplateSent,
        ], 201);
    }
}
