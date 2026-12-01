<?php

namespace App\Domains\WhatsApp\Http\Controllers;

use App\Domains\WhatsApp\Enums\WebhookEventStatus;
use App\Domains\WhatsApp\Jobs\ProcessWhatsAppWebhookJob;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /**
     * Handle Meta WhatsApp webhook verification handshake.
     */
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        $expectedToken = (string) config('whatsapp.verify_token');

        if ($mode === 'subscribe' && $expectedToken !== '' && hash_equals($expectedToken, (string) $token)) {
            return response((string) $challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /**
     * Receive inbound WhatsApp webhook events.
     */
    public function handle(Request $request): JsonResponse
    {
        $appSecret = (string) config('whatsapp.app_secret');

        if ($appSecret === '' && app()->isProduction()) {
            return response()->json(['message' => 'Webhook app secret is not configured.'], 403);
        }

        if ($appSecret !== '' && ! $this->hasValidSignature($request, $appSecret)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 403);
        }

        $payload = $request->all();
        $rawContent = $request->getContent();
        $hashSource = $rawContent !== '' ? $rawContent : (string) json_encode($payload);
        $eventHash = hash('sha256', $hashSource);

        $phoneNumberId = data_get($payload, 'entry.0.changes.0.value.metadata.phone_number_id');
        $matchedAccountId = is_string($phoneNumberId) && $phoneNumberId !== ''
            ? WhatsAppAccount::query()->where('phone_number_id', $phoneNumberId)->value('id')
            : null;

        $event = WhatsAppWebhookEvent::query()->firstOrCreate(
            ['event_hash' => $eventHash],
            [
                'whatsapp_account_id' => $matchedAccountId,
                'object_type' => is_string($payload['object'] ?? null) ? $payload['object'] : null,
                'phone_number_id' => is_string($phoneNumberId) && $phoneNumberId !== '' ? $phoneNumberId : null,
                'payload' => $payload,
                'status' => WebhookEventStatus::Pending,
            ]
        );

        if ($event->wasRecentlyCreated) {
            ProcessWhatsAppWebhookJob::dispatch($event);
        }

        Log::info('WhatsApp webhook received', [
            'event_id' => $event->getKey(),
            'duplicate' => ! $event->wasRecentlyCreated,
            'object' => $request->input('object'),
        ]);

        return response()->json(['status' => 'received'], 200);
    }

    /**
     * Verify Meta X-Hub-Signature-256 HMAC header against the raw request body.
     */
    private function hasValidSignature(Request $request, string $appSecret): bool
    {
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if (! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

        return hash_equals($expected, $header);
    }
}
