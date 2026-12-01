<?php

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Jobs\DispatchBusinessWebhookJob;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Models\Business;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class WebsiteIntegrationService
{
    public const PROVIDER_WEBSITE_API = 'website_api';

    public const PROVIDER_WEBHOOK_CRM = 'webhook_crm';

    /**
     * Generate or rotate a workspace Bearer API key (stored hashed; plaintext returned once).
     */
    public function generateApiKey(Business $business): string
    {
        $plainKey = 'wamp_live_'.$business->getKey().'_'.Str::random(32);

        $existing = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_WEBSITE_API)
            ->first();

        $settings = is_array($existing?->settings) ? $existing->settings : [];
        $settings['key_hash'] = hash('sha256', $plainKey);
        $settings['key_prefix'] = substr($plainKey, 0, 16);
        $settings['rotated_at'] = now()->toIso8601String();

        BusinessIntegration::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'provider' => self::PROVIDER_WEBSITE_API,
            ],
            [
                'name' => 'Website API & Widget',
                'settings' => $settings,
                'status' => IntegrationStatus::Connected,
                'last_checked_at' => now(),
            ]
        );

        return $plainKey;
    }

    /**
     * Revoke the active workspace API key without removing widget preferences.
     */
    public function revokeApiKey(Business $business): void
    {
        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_WEBSITE_API)
            ->first();

        if (! $integration instanceof BusinessIntegration) {
            return;
        }

        $settings = is_array($integration->settings) ? $integration->settings : [];
        unset($settings['key_hash'], $settings['key_prefix']);

        $integration->update([
            'settings' => $settings,
            'status' => IntegrationStatus::Disconnected,
            'last_checked_at' => now(),
        ]);
    }

    /**
     * Update website widget and optional approved-template settings for a workspace.
     *
     * @param  array{widget_greeting?: string, widget_phone?: string, widget_button_label?: string, widget_color?: string, widget_position?: string, auto_send_template?: bool, template_name?: string, template_language?: string}  $attributes
     */
    public function updateWebsiteSettings(Business $business, array $attributes): BusinessIntegration
    {
        $existing = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_WEBSITE_API)
            ->first();

        $settings = is_array($existing?->settings) ? $existing->settings : [];
        $settings['widget_greeting'] = trim((string) ($attributes['widget_greeting'] ?? ($settings['widget_greeting'] ?? 'Hi! I visited your website and would like assistance.')));
        if (array_key_exists('widget_phone', $attributes)) {
            $settings['widget_phone'] = trim((string) $attributes['widget_phone']);
        }
        if (array_key_exists('widget_button_label', $attributes)) {
            $label = trim((string) $attributes['widget_button_label']);
            $settings['widget_button_label'] = $label !== '' ? $label : 'WhatsApp Us';
        }
        if (array_key_exists('widget_color', $attributes)) {
            $color = trim((string) $attributes['widget_color']);
            $settings['widget_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : '#059669';
        }
        if (array_key_exists('widget_position', $attributes)) {
            $pos = (string) $attributes['widget_position'];
            $settings['widget_position'] = in_array($pos, ['left', 'right'], true) ? $pos : 'right';
        }
        $settings['auto_send_template'] = (bool) ($attributes['auto_send_template'] ?? false);
        $settings['template_name'] = trim((string) ($attributes['template_name'] ?? ''));
        $settings['template_language'] = trim((string) ($attributes['template_language'] ?? 'en_US')) ?: 'en_US';

        return BusinessIntegration::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'provider' => self::PROVIDER_WEBSITE_API,
            ],
            [
                'name' => 'Website API & Widget',
                'settings' => $settings,
                'status' => $existing?->status ?? IntegrationStatus::Connected,
                'last_checked_at' => now(),
            ]
        );
    }

    /**
     * Resolve and authenticate a Business workspace from a Bearer website API key.
     */
    public function resolveBusinessFromBearer(?string $bearerToken): ?Business
    {
        $token = trim((string) $bearerToken);

        if (! str_starts_with($token, 'wamp_live_')) {
            return null;
        }

        $parts = explode('_', $token, 4);

        if (count($parts) !== 4 || ! ctype_digit($parts[2]) || $parts[3] === '') {
            return null;
        }

        $businessId = (int) $parts[2];

        $integration = BusinessIntegration::query()
            ->where('business_id', $businessId)
            ->where('provider', self::PROVIDER_WEBSITE_API)
            ->where('status', IntegrationStatus::Connected->value)
            ->with('business')
            ->first();

        if (! $integration instanceof BusinessIntegration || ! $integration->business instanceof Business) {
            return null;
        }

        $storedHash = (string) data_get($integration->settings, 'key_hash', '');

        if ($storedHash === '' || ! hash_equals($storedHash, hash('sha256', $token))) {
            return null;
        }

        return $integration->business;
    }

    /**
     * Validate an outbound webhook URL against SSRF, private IP ranges, and unsafe schemes.
     */
    public function validateWebhookUrl(string $url): void
    {
        $parsed = parse_url(trim($url));

        if (! is_array($parsed)) {
            throw new InvalidArgumentException('Please enter a valid webhook URL.');
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $allowedSchemes = app()->isProduction() ? ['https'] : ['https', 'http'];

        if (! in_array($scheme, $allowedSchemes, true)) {
            $hint = app()->isProduction() ? 'HTTPS is required in production.' : 'Use an HTTP or HTTPS URL.';
            throw new InvalidArgumentException("Invalid webhook URL scheme. {$hint}");
        }

        if (isset($parsed['user']) || isset($parsed['pass'])) {
            throw new InvalidArgumentException('Webhook URLs must not include embedded credentials.');
        }

        $host = strtolower(trim((string) ($parsed['host'] ?? ''), '.[]'));

        if ($host === '' || $host === 'localhost' || Str::endsWith($host, ['.localhost', '.local', '.internal', '.localdomain'])) {
            throw new InvalidArgumentException('Local or internal hostnames are not permitted for webhook URLs.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new InvalidArgumentException('Private or reserved IP addresses are not permitted for webhook URLs.');
            }

            return;
        }

        $resolvedIps = @gethostbynamel($host);

        if (is_array($resolvedIps)) {
            foreach ($resolvedIps as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    throw new InvalidArgumentException('Webhook hostname resolves to a restricted private or reserved network.');
                }
            }
        }
    }

    /**
     * Save a validated outbound CRM/Website webhook URL and ensure a signing secret exists.
     */
    public function saveWebhookEndpoint(Business $business, string $url): BusinessIntegration
    {
        $cleanUrl = trim($url);
        $this->validateWebhookUrl($cleanUrl);

        $existing = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_WEBHOOK_CRM)
            ->first();

        $credentials = is_array($existing?->credentials) ? $existing->credentials : [];

        if (empty($credentials['signing_secret'])) {
            $credentials['signing_secret'] = 'whsec_'.Str::random(32);
        }

        $settings = is_array($existing?->settings) ? $existing->settings : [];
        $settings['webhook_url'] = $cleanUrl;

        return BusinessIntegration::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'provider' => self::PROVIDER_WEBHOOK_CRM,
            ],
            [
                'name' => 'Website / CRM Webhook',
                'credentials' => $credentials,
                'settings' => $settings,
                'status' => IntegrationStatus::Connected,
                'last_checked_at' => now(),
            ]
        );
    }

    /**
     * Queue an outbound webhook event if the business has an active webhook URL configured.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dispatchEvent(Business $business, string $event, array $payload): void
    {
        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_WEBHOOK_CRM)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        $url = trim((string) data_get($integration?->settings, 'webhook_url', ''));

        if (! $integration instanceof BusinessIntegration || $url === '') {
            return;
        }

        DispatchBusinessWebhookJob::dispatch($business->getKey(), $event, $payload);
    }

    /**
     * Queue a normalized appointment webhook event for external websites/CRMs.
     */
    public function dispatchAppointmentEvent(Business $business, string $event, Appointment $appointment): void
    {
        $this->dispatchEvent($business, $event, [
            'appointment_id' => $appointment->getKey(),
            'reference_code' => $appointment->reference_code,
            'status' => $appointment->status->value,
            'patient_name' => $appointment->patient_name,
            'patient_phone' => $appointment->patient_phone,
            'service_name' => $appointment->service_name,
            'scheduled_date' => $appointment->scheduled_date?->format('Y-m-d'),
            'scheduled_time' => $appointment->scheduled_time,
        ]);
    }

    /**
     * Update an appointment's status within the business workspace and dispatch its webhook event.
     */
    public function updateAppointmentStatus(Business $business, int $appointmentId, AppointmentStatus $status): Appointment
    {
        $appointment = $business->appointments()->findOrFail($appointmentId);
        $appointment->update(['status' => $status]);

        $event = match ($status) {
            AppointmentStatus::Confirmed => 'appointment.confirmed',
            AppointmentStatus::Cancelled => 'appointment.cancelled',
            AppointmentStatus::PendingApproval => 'appointment.updated',
        };

        $this->dispatchAppointmentEvent($business, $event, $appointment);

        $calendar = app(ExternalCalendarService::class);
        if ($status === AppointmentStatus::Confirmed) {
            $calendar->pushAppointmentToGoogle($business, $appointment);
        } elseif ($status === AppointmentStatus::Cancelled) {
            $calendar->deleteAppointmentFromGoogle($business, $appointment);
        }

        return $appointment;
    }

    /**
     * Synchronously deliver a test webhook event from Integrations Hub.
     *
     * @return array{ok: bool, status: ?int, message: string}
     */
    public function sendTestWebhook(Business $business): array
    {
        return $this->deliverWebhookPayload($business->getKey(), 'webhook.test', [
            'message' => 'Test event from WhatsApp Agent Marketplace.',
            'business_slug' => $business->slug,
        ]);
    }

    /**
     * Sign and deliver an outbound webhook HTTP POST while enforcing SSRF checks.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: ?int, message: string}
     */
    public function deliverWebhookPayload(int $businessId, string $event, array $payload): array
    {
        $integration = BusinessIntegration::query()
            ->where('business_id', $businessId)
            ->where('provider', self::PROVIDER_WEBHOOK_CRM)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        $url = trim((string) data_get($integration?->settings, 'webhook_url', ''));

        if (! $integration instanceof BusinessIntegration || $url === '') {
            return ['ok' => false, 'status' => null, 'message' => 'No webhook URL configured.'];
        }

        try {
            $this->validateWebhookUrl($url);
        } catch (InvalidArgumentException $exception) {
            $this->recordDeliveryResult($integration, false, null, $exception->getMessage());

            return ['ok' => false, 'status' => null, 'message' => $exception->getMessage()];
        }

        $secret = (string) data_get($integration->credentials, 'signing_secret', '');
        $body = [
            'event' => $event,
            'business_id' => $businessId,
            'timestamp' => now()->toIso8601String(),
            'data' => $payload,
        ];
        $encoded = json_encode($body, JSON_UNESCAPED_SLASHES) ?: '{}';
        $signature = $secret !== '' ? 'sha256='.hash_hmac('sha256', $encoded, $secret) : '';

        try {
            $response = $this->httpClient()
                ->withHeaders(array_filter([
                    'X-WAMP-Event' => $event,
                    'X-WAMP-Signature' => $signature,
                ]))
                ->withBody($encoded, 'application/json')
                ->post($url);

            $ok = $response->successful();
            $status = $response->status();
            $message = $ok
                ? "Delivered ({$status})."
                : "Endpoint returned HTTP {$status}.";

            $this->recordDeliveryResult($integration, $ok, $status, $message);

            return ['ok' => $ok, 'status' => $status, 'message' => $message];
        } catch (Throwable $exception) {
            $this->recordDeliveryResult($integration, false, null, $exception->getMessage());

            return ['ok' => false, 'status' => null, 'message' => $exception->getMessage()];
        }
    }

    /**
     * Persist the latest webhook delivery outcome onto integration settings.
     */
    private function recordDeliveryResult(
        BusinessIntegration $integration,
        bool $ok,
        ?int $status,
        string $message,
    ): void {
        $settings = is_array($integration->settings) ? $integration->settings : [];
        $settings['last_delivery_ok'] = $ok;
        $settings['last_delivery_status'] = $status;
        $settings['last_delivery_message'] = Str::limit($message, 200);
        $settings['last_delivery_at'] = now()->toIso8601String();

        $integration->update([
            'settings' => $settings,
            'last_checked_at' => now(),
        ]);
    }

    /**
     * Build a hardened HTTP client that blocks redirects to prevent SSRF bypasses.
     */
    private function httpClient(): PendingRequest
    {
        $request = Http::acceptJson()
            ->timeout(5)
            ->withoutRedirecting();

        $caBundle = trim((string) config('whatsapp.ca_bundle'));
        if ($caBundle !== '' && is_file($caBundle)) {
            return $request->withOptions(['verify' => $caBundle]);
        }

        if (trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === ''
            && is_file(storage_path('certs/cacert.pem'))) {
            return $request->withOptions(['verify' => storage_path('certs/cacert.pem')]);
        }

        return $request;
    }
}
