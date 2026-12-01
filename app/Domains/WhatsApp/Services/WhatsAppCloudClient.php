<?php

namespace App\Domains\WhatsApp\Services;

use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Events\WhatsAppAccountConnected;
use App\Domains\WhatsApp\Exceptions\WhatsAppConnectionException;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppCloudClient
{
    /**
     * Return whether Meta Embedded Signup OAuth is configured for multi-client onboarding.
     *
     * @return array{enabled: bool, app_id: string, config_id: string, api_version: string}
     */
    public function embeddedSignupConfig(): array
    {
        $appId = trim((string) config('whatsapp.meta_app_id'));
        $configId = trim((string) config('whatsapp.embedded_signup_config_id'));
        $apiVersion = trim((string) config('whatsapp.api_version', 'v22.0'), '/') ?: 'v22.0';

        return [
            'enabled' => $appId !== '' && $configId !== '',
            'app_id' => $appId,
            'config_id' => $configId,
            'api_version' => $apiVersion,
        ];
    }

    /**
     * Exchange a Meta Embedded Signup OAuth code, subscribe WABA webhooks, and attach the line to a business.
     *
     * @throws RequestException
     */
    public function completeEmbeddedSignup(
        Business $business,
        string $code,
        string $wabaId,
        string $phoneNumberId,
    ): WhatsAppAccount {
        $metaAppId = trim((string) config('whatsapp.meta_app_id'));
        $appSecret = trim((string) config('whatsapp.app_secret'));

        if ($metaAppId === '' || $appSecret === '') {
            Log::error('Meta Embedded Signup is missing WHATSAPP_META_APP_ID or WHATSAPP_APP_SECRET.');

            throw new WhatsAppConnectionException('WhatsApp sign-up is not set up on this platform yet. Please contact support.');
        }

        $tokenResponse = $this->httpRequest()
            ->get($this->endpoint('oauth/access_token'), [
                'client_id' => $metaAppId,
                'client_secret' => $appSecret,
                'code' => trim($code),
            ])
            ->throw()
            ->json() ?? [];

        $accessToken = trim((string) ($tokenResponse['access_token'] ?? ''));

        if ($accessToken === '') {
            throw new WhatsAppConnectionException('Meta did not finish the sign-up. Please try connecting again.');
        }

        $this->client($accessToken)
            ->post($this->endpoint("{$wabaId}/subscribed_apps"))
            ->throw();

        return $this->connectManagedLine(
            business: $business,
            wabaId: trim($wabaId),
            phoneNumberId: trim($phoneNumberId),
            accessToken: $accessToken,
            source: 'embedded_signup',
        );
    }

    /**
     * Verify a Meta WhatsApp line and attach it exclusively to a single business workspace.
     */
    public function connectManagedLine(
        Business $business,
        string $wabaId,
        string $phoneNumberId,
        string $accessToken,
        string $source = 'one_click_connect',
    ): WhatsAppAccount {
        $existing = WhatsAppAccount::query()
            ->where('phone_number_id', $phoneNumberId)
            ->first();

        $configuredTestPhoneId = trim((string) config('whatsapp.test_account.phone_number_id'));
        $canReassignLocalSandbox = app()->isLocal()
            && config('whatsapp.allow_local_test_reassign', true)
            && $configuredTestPhoneId !== ''
            && $phoneNumberId === $configuredTestPhoneId
            && in_array($source, ['one_click_connect', 'wizard_connect'], true);

        if ($existing instanceof WhatsAppAccount && $existing->business_id !== $business->getKey() && ! $canReassignLocalSandbox) {
            throw new WhatsAppConnectionException(
                "This WhatsApp number ({$phoneNumberId}) is already connected to another workspace. Each business needs its own WhatsApp number or must disconnect the existing line first."
            );
        }

        $details = $this->verifyPhoneNumberConnection($phoneNumberId, $accessToken);

        if ($existing instanceof WhatsAppAccount && $existing->business_id !== $business->getKey() && $canReassignLocalSandbox) {
            $existing->delete();
        }

        $account = WhatsAppAccount::query()->updateOrCreate(
            ['phone_number_id' => $phoneNumberId],
            [
                'business_id' => $business->getKey(),
                'label' => 'Primary WhatsApp Line',
                'waba_id' => $wabaId,
                'display_phone_number' => $details['display_phone_number'] ?? null,
                'verified_name' => $details['verified_name'] ?? $business->name,
                'access_token' => $accessToken,
                'status' => WhatsAppAccountStatus::Connected,
                'last_verified_at' => now(),
                'metadata' => [
                    'quality_rating' => $details['quality_rating'] ?? null,
                    'source' => $source,
                ],
            ]
        );

        WhatsAppAccountConnected::dispatch($account);

        return $account;
    }

    /**
     * Verify a phone number ID and access token against the Meta Graph API.
     *
     * @return array{id?: string, display_phone_number?: string, verified_name?: string, quality_rating?: string}
     *
     * @throws RequestException
     */
    public function verifyPhoneNumberConnection(string $phoneNumberId, string $accessToken): array
    {
        $response = $this->client($accessToken)
            ->get($this->endpoint($phoneNumberId), [
                'fields' => 'display_phone_number,verified_name,quality_rating',
            ])
            ->throw();

        $payload = $response->json() ?? [];

        Log::info('WhatsApp Graph API phone verification response', [
            'phone_number_id' => $phoneNumberId,
            'status' => $response->status(),
            'response' => $payload,
        ]);

        return $payload;
    }

    /**
     * Send a free-form text message through the WhatsApp Cloud API.
     *
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function sendTextMessage(
        WhatsAppAccount $account,
        string $recipientPhone,
        string $body,
        bool $previewUrl = false,
    ): array {
        $to = $this->normalizePhoneNumber($recipientPhone);

        $payload = $this->postMessages($account, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'preview_url' => $previewUrl,
                'body' => $body,
            ],
        ]);

        Log::info('WhatsApp Graph API sendTextMessage response', [
            'phone_number_id' => $account->phone_number_id,
            'to' => $to,
            'status' => 200,
            'response' => $payload,
        ]);

        return $payload;
    }

    /**
     * Send a pre-approved template message through the WhatsApp Cloud API.
     *
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function sendTemplateMessage(
        WhatsAppAccount $account,
        string $recipientPhone,
        string $templateName,
        string $languageCode = 'en_US',
        array $components = [],
    ): array {
        $to = $this->normalizePhoneNumber($recipientPhone);

        $template = [
            'name' => $templateName,
            'language' => [
                'code' => $languageCode,
            ],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        $payload = $this->postMessages($account, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ]);

        Log::info('WhatsApp Graph API sendTemplateMessage response', [
            'phone_number_id' => $account->phone_number_id,
            'to' => $to,
            'template' => $templateName,
            'status' => 200,
            'response' => $payload,
        ]);

        return $payload;
    }

    /**
     * Turn a failure while connecting a number into a message that is safe to show the workspace user.
     *
     * Messages we wrote for users, and Meta's own error text, are shown. Anything else (network, database,
     * or code errors) is logged and replaced with a generic message so internal details never reach the page.
     */
    public function describeConnectionError(Throwable $exception): string
    {
        if ($exception instanceof WhatsAppConnectionException) {
            return $exception->getMessage();
        }

        if ($exception instanceof RequestException) {
            $metaMessage = data_get($exception->response?->json(), 'error.error_user_msg')
                ?? data_get($exception->response?->json(), 'error.message');

            if (is_string($metaMessage) && $metaMessage !== '') {
                return "Meta could not connect this number: {$metaMessage}";
            }
        }

        Log::error('WhatsApp number connection failed', [
            'exception' => $exception::class,
            'error' => $exception->getMessage(),
        ]);

        return 'We could not connect your WhatsApp number. Please try again, or contact support if this keeps happening.';
    }

    /**
     * Submit a new message template to Meta for approval under the account's WhatsApp Business Account.
     *
     * @param  array<int, string>  $bodyExamples  Sample values for each {{n}} placeholder, in order.
     * @return array{id?: string, status?: string, category?: string}
     *
     * @throws RequestException
     */
    public function createMessageTemplate(
        WhatsAppAccount $account,
        string $name,
        string $languageCode,
        string $category,
        string $bodyText,
        array $bodyExamples = [],
    ): array {
        return $this->client((string) $account->access_token)
            ->post($this->endpoint("{$account->waba_id}/message_templates"), [
                'name' => $name,
                'language' => $languageCode,
                'category' => strtoupper($category),
                'components' => [$this->templateBodyComponent($bodyText, $bodyExamples)],
            ])
            ->throw()
            ->json() ?? [];
    }

    /**
     * Edit the body of an existing (typically rejected or paused) template and send it back for review.
     *
     * @param  array<int, string>  $bodyExamples
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function updateMessageTemplate(
        WhatsAppAccount $account,
        string $metaTemplateId,
        string $bodyText,
        array $bodyExamples = [],
    ): array {
        return $this->client((string) $account->access_token)
            ->post($this->endpoint($metaTemplateId), [
                'components' => [$this->templateBodyComponent($bodyText, $bodyExamples)],
            ])
            ->throw()
            ->json() ?? [];
    }

    /**
     * Look up a template by name and language on the account's WhatsApp Business Account.
     *
     * @return array{id?: string, name?: string, language?: string, status?: string, category?: string, rejected_reason?: string}|null
     *
     * @throws RequestException
     */
    public function findMessageTemplate(WhatsAppAccount $account, string $name, string $languageCode): ?array
    {
        $rows = $this->client((string) $account->access_token)
            ->get($this->endpoint("{$account->waba_id}/message_templates"), [
                'name' => $name,
                'fields' => 'id,name,language,status,category,rejected_reason',
                'limit' => 25,
            ])
            ->throw()
            ->json('data');

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && ($row['name'] ?? null) === $name && ($row['language'] ?? null) === $languageCode) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Fetch message templates registered on the account's WhatsApp Business Account.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws RequestException
     */
    public function listMessageTemplates(WhatsAppAccount $account, int $limit = 100): array
    {
        $rows = $this->client((string) $account->access_token)
            ->get($this->endpoint("{$account->waba_id}/message_templates"), [
                'fields' => 'id,name,language,status,category,rejected_reason,components',
                'limit' => $limit,
            ])
            ->throw()
            ->json('data');

        return is_array($rows)
            ? array_values(array_filter($rows, 'is_array'))
            : [];
    }

    /**
     * Build the BODY component, adding the sample values Meta requires when the text has placeholders.
     *
     * @param  array<int, string>  $bodyExamples
     * @return array<string, mixed>
     */
    private function templateBodyComponent(string $bodyText, array $bodyExamples): array
    {
        $component = ['type' => 'BODY', 'text' => $bodyText];

        if ($bodyExamples !== []) {
            $component['example'] = ['body_text' => [array_values($bodyExamples)]];
        }

        return $component;
    }

    /**
     * Post a message payload to Meta Graph API and flag token/auth failures on the account.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    private function postMessages(WhatsAppAccount $account, array $body): array
    {
        try {
            $response = $this->client((string) $account->access_token)
                ->post($this->endpoint("{$account->phone_number_id}/messages"), $body)
                ->throw();

            return $response->json() ?? [];
        } catch (RequestException $exception) {
            $status = $exception->response?->status();
            $errorCode = (int) data_get($exception->response?->json(), 'error.code', 0);
            $metaMessage = (string) data_get($exception->response?->json(), 'error.message', $exception->getMessage());

            if ($status === 401 || $errorCode === 190) {
                $metadata = is_array($account->metadata) ? $account->metadata : [];
                $metadata['last_error'] = $metaMessage;
                $metadata['last_error_at'] = now()->toIso8601String();

                $account->update([
                    'status' => WhatsAppAccountStatus::Error,
                    'metadata' => $metadata,
                ]);
            }

            throw $exception;
        }
    }

    /**
     * Build an authenticated Graph API HTTP client.
     */
    private function client(string $accessToken): PendingRequest
    {
        return $this->httpRequest()->withToken($accessToken);
    }

    /**
     * Build a base Graph API HTTP client with Windows CA bundle fallback if needed.
     */
    private function httpRequest(): PendingRequest
    {
        $request = Http::acceptJson()
            ->asJson()
            ->timeout(15);

        $caBundle = $this->resolveCaBundle();

        if ($caBundle !== null) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        return $request;
    }

    /**
     * Resolve an explicit or fallback CA bundle when php.ini has no curl.cainfo configured.
     */
    private function resolveCaBundle(): ?string
    {
        $configured = trim((string) config('whatsapp.ca_bundle'));

        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $hasIniCa = trim((string) ini_get('curl.cainfo')) !== ''
            || trim((string) ini_get('openssl.cafile')) !== '';

        if (! $hasIniCa) {
            $localBundle = storage_path('certs/cacert.pem');

            if (is_file($localBundle)) {
                return $localBundle;
            }
        }

        return null;
    }

    /**
     * Build the full Graph API endpoint URL for a given path.
     */
    private function endpoint(string $path): string
    {
        $baseUrl = rtrim((string) config('whatsapp.base_url'), '/');
        $version = trim((string) config('whatsapp.api_version'), '/');

        return "{$baseUrl}/{$version}/".ltrim($path, '/');
    }

    /**
     * Strip formatting characters so E.164 digits match Meta Cloud API requirements.
     */
    private function normalizePhoneNumber(string $phoneNumber): string
    {
        return preg_replace('/[^\d]/', '', $phoneNumber) ?? $phoneNumber;
    }
}
