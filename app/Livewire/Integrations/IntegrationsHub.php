<?php

namespace App\Livewire\Integrations;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Website Widget')]
class IntegrationsHub extends Component
{
    public string $crmWebhookUrl = '';

    public string $widgetGreeting = 'Hi! I visited your website and would like assistance.';

    public string $widgetPhone = '';

    public string $widgetButtonLabel = 'WhatsApp Us';

    public string $widgetColor = '#059669';

    public string $widgetPosition = 'right';

    public bool $autoSendTemplate = false;

    public string $templateName = '';

    public string $templateLanguage = 'en_US';

    public ?string $plainApiKey = null;

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $business = Auth::user()?->currentBusiness();

        if ($business instanceof Business) {
            $crm = $business->businessIntegrations()
                ->where('provider', WebsiteIntegrationService::PROVIDER_WEBHOOK_CRM)
                ->first();
            $this->crmWebhookUrl = (string) data_get($crm?->settings, 'webhook_url', '');

            $website = $business->businessIntegrations()
                ->where('provider', WebsiteIntegrationService::PROVIDER_WEBSITE_API)
                ->first();
            $this->widgetGreeting = (string) data_get(
                $website?->settings,
                'widget_greeting',
                "Hi {$business->name}, I visited your website and need assistance."
            );
            $connectedAccount = $business->whatsappAccounts()
                ->where('status', WhatsAppAccountStatus::Connected->value)
                ->latest('id')
                ->first();
            $this->widgetPhone = (string) (data_get($website?->settings, 'widget_phone')
                ?: ($connectedAccount?->display_phone_number ?? ''));
            $this->widgetButtonLabel = (string) data_get($website?->settings, 'widget_button_label', 'WhatsApp Us');
            $this->widgetColor = (string) data_get($website?->settings, 'widget_color', '#059669');
            $this->widgetPosition = (string) data_get($website?->settings, 'widget_position', 'right');
            $this->autoSendTemplate = (bool) data_get($website?->settings, 'auto_send_template', false);
            $this->templateName = (string) data_get($website?->settings, 'template_name', '');
            $this->templateLanguage = (string) data_get($website?->settings, 'template_language', 'en_US');
        }
    }

    /**
     * Save and validate the Website / CRM Webhook URL with SSRF protection.
     */
    public function saveCrmWebhook(WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $validated = $this->validate([
            'crmWebhookUrl' => ['required', 'url', 'max:255'],
        ]);

        try {
            $service->saveWebhookEndpoint($business, $validated['crmWebhookUrl']);
        } catch (InvalidArgumentException $exception) {
            $this->addError('crmWebhookUrl', $exception->getMessage());

            return;
        }

        $this->statusMessage = 'Website / CRM webhook saved with HMAC signing secret.';
    }

    /**
     * Deliver an immediate signed test event to the configured webhook endpoint.
     */
    public function testCrmWebhook(WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $result = $service->sendTestWebhook($business);

        if ($result['ok']) {
            $this->statusMessage = "Test webhook delivered ({$result['status']}).";
        } else {
            $this->errorMessage = "Test webhook failed: {$result['message']}";
        }
    }

    /**
     * Generate or rotate the workspace Website API Key (plaintext shown once).
     */
    public function generateWebsiteApiKey(WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $this->plainApiKey = $service->generateApiKey($business);
        $this->statusMessage = 'Website API key generated. Copy it now—it will not be shown again.';
    }

    /**
     * Revoke the active workspace Website API Key.
     */
    public function revokeWebsiteApiKey(WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $service->revokeApiKey($business);
        $this->plainApiKey = null;
        $this->statusMessage = 'Website API key revoked.';
    }

    /**
     * Save website chat widget greeting and optional approved WhatsApp template auto-send config.
     */
    public function saveWebsiteSettings(WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $validated = $this->validate([
            'widgetGreeting' => ['required', 'string', 'max:240'],
            'widgetPhone' => ['nullable', 'string', 'max:25'],
            'widgetButtonLabel' => ['required', 'string', 'max:40'],
            'widgetColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'widgetPosition' => ['required', 'in:left,right'],
            'autoSendTemplate' => ['boolean'],
            'templateName' => ['nullable', 'string', 'max:120'],
            'templateLanguage' => ['required', 'string', 'max:20'],
        ]);

        if ($this->autoSendTemplate && trim((string) ($validated['templateName'] ?? '')) === '') {
            $this->addError('templateName', 'Enter an approved Meta template name when auto-greeting is enabled.');

            return;
        }

        $service->updateWebsiteSettings($business, [
            'widget_greeting' => $validated['widgetGreeting'],
            'widget_phone' => (string) ($validated['widgetPhone'] ?? ''),
            'widget_button_label' => $validated['widgetButtonLabel'],
            'widget_color' => $validated['widgetColor'],
            'widget_position' => $validated['widgetPosition'],
            'auto_send_template' => $this->autoSendTemplate,
            'template_name' => (string) ($validated['templateName'] ?? ''),
            'template_language' => $validated['templateLanguage'],
        ]);

        $this->statusMessage = 'Website widget & template settings saved.';
    }

    /**
     * Confirm a pending appointment booked by an AI agent.
     */
    public function confirmAppointment(int $appointmentId, WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireInboxOperator();
        $appointment = $service->updateAppointmentStatus($business, $appointmentId, AppointmentStatus::Confirmed);

        $this->statusMessage = "Appointment {$appointment->reference_code} confirmed.";
    }

    /**
     * Cancel an appointment and free its time slot.
     */
    public function cancelAppointment(int $appointmentId, WebsiteIntegrationService $service): void
    {
        $this->resetFeedback();
        $business = $this->requireInboxOperator();
        $appointment = $service->updateAppointmentStatus($business, $appointmentId, AppointmentStatus::Cancelled);

        $this->statusMessage = "Appointment {$appointment->reference_code} cancelled.";
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        $crmIntegration = $business?->businessIntegrations()
            ->where('provider', WebsiteIntegrationService::PROVIDER_WEBHOOK_CRM)
            ->first();

        $websiteIntegration = $business?->businessIntegrations()
            ->where('provider', WebsiteIntegrationService::PROVIDER_WEBSITE_API)
            ->first();

        $connectedAccount = $business?->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected->value)
            ->latest('id')
            ->first();

        $appointments = $business?->appointments()
            ->with('installedAgent')
            ->latest('id')
            ->limit(20)
            ->get() ?? collect();

        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);
        $canOperateInbox = $business instanceof Business && ($user?->canOperateInboxFor($business) ?? false);

        return view('livewire.integrations.integrations-hub', [
            'business' => $business,
            'crmIntegration' => $crmIntegration,
            'websiteIntegration' => $websiteIntegration,
            'connectedAccount' => $connectedAccount,
            'appointments' => $appointments,
            'canManage' => $canManage,
            'canOperateInbox' => $canOperateInbox,
        ]);
    }

    private function requireAuthorizedBusiness(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage integrations.');
        }

        return $business;
    }

    private function requireInboxOperator(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canOperateInboxFor($business)) {
            abort(403, 'You do not have permission to manage appointments.');
        }

        return $business;
    }

    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}
