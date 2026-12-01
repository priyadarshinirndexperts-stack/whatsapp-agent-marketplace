<?php

use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Delete raw webhook payloads past their retention period (see config/whatsapp.php).
| Requires the scheduler: run "php artisan schedule:run" every minute from cron, or "php artisan schedule:work".
*/
Schedule::command('model:prune', [
    '--model' => [WhatsAppWebhookEvent::class],
])->daily()->onOneServer()->withoutOverlapping();
