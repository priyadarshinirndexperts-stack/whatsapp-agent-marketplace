<?php

namespace App\Console\Commands;

use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;

class WhatsAppSendTestMessage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'whatsapp:send-test
                            {to : Recipient WhatsApp number with country code}
                            {message=Hello from WhatsApp AI Agent Marketplace! : Text message body}
                            {--account= : Optional WhatsAppAccount ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a developer test message through a connected Meta WhatsApp line';

    /**
     * Execute the console command.
     */
    public function handle(WhatsAppCloudClient $client): int
    {
        $accountId = $this->option('account');

        $account = $accountId !== null
            ? WhatsAppAccount::query()->find($accountId)
            : WhatsAppAccount::query()->latest('id')->first();

        if (! $account instanceof WhatsAppAccount) {
            $this->error('No connected WhatsApp account found. Run php artisan whatsapp:sync-test-account first.');

            return self::FAILURE;
        }

        try {
            $result = $client->sendTextMessage(
                $account,
                (string) $this->argument('to'),
                (string) $this->argument('message')
            );
        } catch (RequestException $exception) {
            $message = data_get($exception->response?->json(), 'error.message', $exception->getMessage());
            $this->error("Meta send failed: {$message}");

            return self::FAILURE;
        }

        $messageId = data_get($result, 'messages.0.id', 'unknown');
        $this->info("Test message sent successfully (Message ID: {$messageId}).");

        return self::SUCCESS;
    }
}
