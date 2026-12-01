<?php

namespace App\Console\Commands;

use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Models\Business;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;

class WhatsAppSyncTestAccount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'whatsapp:sync-test-account {--business=demo-clinic : The business slug to attach the test number to}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify and attach the platform Meta test WhatsApp number from .env to a workspace';

    /**
     * Execute the console command.
     */
    public function handle(WhatsAppCloudClient $client): int
    {
        $wabaId = trim((string) config('whatsapp.test_account.waba_id'));
        $phoneNumberId = trim((string) config('whatsapp.test_account.phone_number_id'));
        $accessToken = trim((string) config('whatsapp.test_account.access_token'));

        if ($wabaId === '' || $phoneNumberId === '' || $accessToken === '') {
            $this->error('Missing WHATSAPP_TEST_WABA_ID, WHATSAPP_TEST_PHONE_NUMBER_ID, or WHATSAPP_TEST_ACCESS_TOKEN in .env.');

            return self::FAILURE;
        }

        $businessSlug = (string) $this->option('business');
        $business = Business::query()->firstWhere('slug', $businessSlug)
            ?? Business::query()->orderBy('id')->first();

        if (! $business instanceof Business) {
            $this->error('No business workspace found. Run php artisan db:seed first.');

            return self::FAILURE;
        }

        try {
            $details = $client->verifyPhoneNumberConnection($phoneNumberId, $accessToken);
        } catch (RequestException $exception) {
            $message = data_get($exception->response?->json(), 'error.message', $exception->getMessage());
            $this->error("Meta verification failed: {$message}");

            return self::FAILURE;
        }

        $account = WhatsAppAccount::query()->updateOrCreate(
            ['phone_number_id' => $phoneNumberId],
            [
                'business_id' => $business->getKey(),
                'label' => 'WhatsApp Business Line',
                'waba_id' => $wabaId,
                'display_phone_number' => $details['display_phone_number'] ?? null,
                'verified_name' => $details['verified_name'] ?? $business->name,
                'access_token' => $accessToken,
                'status' => WhatsAppAccountStatus::Connected,
                'last_verified_at' => now(),
                'metadata' => [
                    'quality_rating' => $details['quality_rating'] ?? null,
                    'source' => 'cli_sync',
                ],
            ]
        );

        $this->info("Connected {$account->display_phone_number} ({$account->verified_name}) to {$business->name}.");

        return self::SUCCESS;
    }
}
