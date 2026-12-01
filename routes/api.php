<?php

use App\Domains\Integrations\Http\Controllers\WebsiteLeadController;
use App\Domains\WhatsApp\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks/whatsapp')->group(function (): void {
    Route::get('/', [WebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
    Route::post('/', [WebhookController::class, 'handle'])->name('webhooks.whatsapp.handle');
});

Route::prefix('v1/websites')->group(function (): void {
    Route::post('/leads', [WebsiteLeadController::class, 'store'])->name('api.v1.websites.leads');
});
