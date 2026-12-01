<?php

namespace App\Providers;

use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\Inbox\Listeners\HandleWhatsAppMessageStatusUpdated;
use App\Domains\Inbox\Listeners\HandleWhatsAppTemplateStatusUpdated;
use App\Domains\Inbox\Listeners\SubmitStarterTemplatesToMeta;
use App\Domains\WhatsApp\Events\WhatsAppAccountConnected;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Events\WhatsAppMessageStatusUpdated;
use App\Domains\WhatsApp\Events\WhatsAppTemplateStatusUpdated;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureTrustedProxies();

        Event::listen(WhatsAppMessageReceived::class, HandleWhatsAppMessageReceived::class);
        Event::listen(WhatsAppMessageStatusUpdated::class, HandleWhatsAppMessageStatusUpdated::class);
        Event::listen(WhatsAppAccountConnected::class, SubmitStarterTemplatesToMeta::class);
        Event::listen(WhatsAppTemplateStatusUpdated::class, HandleWhatsAppTemplateStatusUpdated::class);
    }

    /**
     * Trust only the proxies listed in TRUSTED_PROXIES; locally, trust any proxy so tunnels such as ngrok work.
     */
    private function configureTrustedProxies(): void
    {
        $configured = trim((string) config('app.trusted_proxies'));

        if ($configured === '' && $this->app->isLocal()) {
            $configured = '*';
        }

        if ($configured === '') {
            return;
        }

        TrustProxies::at($configured === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $configured)))));
    }
}
