<?php

namespace App\Domains\Integrations\Http\Controllers;

use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Illuminate\Http\Response;

class WebsiteWidgetController
{
    /**
     * Serve a lightweight, secret-free floating WhatsApp widget script for a business website.
     */
    public function script(string $slug): Response
    {
        $business = Business::query()->where('slug', $slug)->first();
        $account = $business?->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected->value)
            ->latest('id')
            ->first();

        $websiteConfig = $business?->businessIntegrations()
            ->where('provider', WebsiteIntegrationService::PROVIDER_WEBSITE_API)
            ->first();

        $rawPhone = (string) ($account?->display_phone_number ?: data_get($websiteConfig?->settings, 'widget_phone', ''));
        $digits = preg_replace('/[^\d]/', '', $rawPhone) ?? '';

        if (! $business instanceof Business || ! $account instanceof WhatsAppAccount || $digits === '') {
            return response(
                '/* WhatsApp widget inactive: no connected WhatsApp Business number found. */',
                200,
                ['Content-Type' => 'application/javascript; charset=UTF-8', 'Cache-Control' => 'public, max-age=120']
            );
        }

        $greeting = trim((string) data_get(
            $websiteConfig?->settings,
            'widget_greeting',
            "Hi {$business->name}, I visited your website and need assistance."
        ));
        $buttonLabel = trim((string) data_get($websiteConfig?->settings, 'widget_button_label', 'WhatsApp Us')) ?: 'WhatsApp Us';
        $rawColor = (string) data_get($websiteConfig?->settings, 'widget_color', '#059669');
        $buttonColor = preg_match('/^#[0-9a-fA-F]{6}$/', $rawColor) === 1 ? $rawColor : '#059669';
        $side = data_get($websiteConfig?->settings, 'widget_position', 'right') === 'left' ? 'left' : 'right';

        $waUrl = 'https://wa.me/'.$digits.'?text='.rawurlencode($greeting);
        $label = 'Chat with '.$business->name;

        $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
        $waUrlJs = json_encode($waUrl, $jsonFlags) ?: '""';
        $labelJs = json_encode($label, $jsonFlags) ?: '""';
        $buttonTextJs = json_encode($buttonLabel, $jsonFlags) ?: '"WhatsApp Us"';

        $script = <<<JS
(function () {
    if (document.getElementById('wamp-whatsapp-widget')) { return; }
    var link = document.createElement('a');
    link.id = 'wamp-whatsapp-widget';
    link.href = {$waUrlJs};
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.setAttribute('aria-label', {$labelJs});
    link.textContent = {$buttonTextJs};
    link.style.cssText = 'position:fixed;{$side}:20px;bottom:20px;z-index:99999;background:{$buttonColor};color:#ffffff;font-family:system-ui,-apple-system,sans-serif;font-size:14px;font-weight:600;padding:12px 18px;border-radius:9999px;text-decoration:none;box-shadow:0 10px 25px rgba(15,23,42,0.22);';
    var mount = function () { document.body && document.body.appendChild(link); };
    if (document.body) { mount(); } else { document.addEventListener('DOMContentLoaded', mount); }
})();
JS;

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
