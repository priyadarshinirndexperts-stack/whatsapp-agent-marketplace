<?php

namespace Tests\Feature;

use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\WhatsApp\AccountsManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_connect_whatsapp_in_one_click_without_entering_tokens(): void
    {
        config([
            'whatsapp.test_account.waba_id' => '112233445566',
            'whatsapp.test_account.phone_number_id' => '987654321000',
            'whatsapp.test_account.access_token' => 'EAAG_platform_managed_token',
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'id' => '987654321000',
                'display_phone_number' => '+1 555 010 9999',
                'verified_name' => 'Demo Care Clinic',
                'quality_rating' => 'GREEN',
            ], 200),
        ]);

        $user = User::factory()->create();
        $business = Business::factory()->create(['name' => 'Demo Care Clinic']);
        $business->users()->attach($user->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($user);

        Livewire::test(AccountsManager::class)
            ->assertDontSee('WABA ID')
            ->assertDontSee('Access Token')
            ->assertDontSee('WHATSAPP_VERIFY_TOKEN')
            ->call('connectWithMeta')
            ->assertHasNoErrors()
            ->assertSee('+1 555 010 9999')
            ->assertSee('Demo Care Clinic')
            ->assertSee('Connected');

        $account = WhatsAppAccount::query()->where('phone_number_id', '987654321000')->firstOrFail();

        $this->assertSame(WhatsAppAccountStatus::Connected, $account->status);
        $this->assertSame('EAAG_platform_managed_token', $account->access_token);

        $rawEncryptedToken = DB::table('whatsapp_accounts')
            ->where('id', $account->id)
            ->value('access_token');

        $this->assertNotSame('EAAG_platform_managed_token', $rawEncryptedToken);
    }

    public function test_owner_can_disconnect_whatsapp_channel(): void
    {
        $user = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($user->id, ['role' => BusinessRole::Owner->value]);

        $account = WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountsManager::class)
            ->call('disconnectAccount', $account->id)
            ->assertHasNoErrors()
            ->assertSee('WhatsApp channel disconnected.');

        $this->assertDatabaseMissing('whatsapp_accounts', ['id' => $account->id]);
    }

    public function test_operator_role_cannot_connect_whatsapp_channel(): void
    {
        config([
            'whatsapp.test_account.waba_id' => '112233445566',
            'whatsapp.test_account.phone_number_id' => '987654321003',
            'whatsapp.test_account.access_token' => 'EAAG_token',
        ]);

        $user = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($user->id, ['role' => BusinessRole::Operator->value]);

        $this->actingAs($user);

        Livewire::test(AccountsManager::class)
            ->call('connectWithMeta')
            ->assertForbidden();
    }

    public function test_developer_cli_can_sync_test_number_and_send_test_message(): void
    {
        config([
            'whatsapp.test_account.waba_id' => '112233445566',
            'whatsapp.test_account.phone_number_id' => '987654321004',
            'whatsapp.test_account.access_token' => 'EAAG_cli_token',
        ]);

        Http::fake([
            'https://graph.facebook.com/*/987654321004*' => Http::response([
                'id' => '987654321004',
                'display_phone_number' => '+1 555 019 1234',
                'verified_name' => 'Clinic Sandbox',
                'quality_rating' => 'GREEN',
            ], 200),
            'https://graph.facebook.com/*/987654321004/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [
                    ['id' => 'wamid.cli.test.1'],
                ],
            ], 200),
        ]);

        $business = Business::factory()->create([
            'slug' => 'demo-clinic',
            'name' => 'Demo Care Clinic',
        ]);

        $this->artisan('whatsapp:sync-test-account', ['--business' => $business->slug])
            ->assertSuccessful();

        $this->assertDatabaseHas('whatsapp_accounts', [
            'business_id' => $business->id,
            'phone_number_id' => '987654321004',
            'display_phone_number' => '+1 555 019 1234',
        ]);

        $this->artisan('whatsapp:send-test', [
            'to' => '+1 555-222-3333',
            'message' => 'CLI test ping',
        ])->assertSuccessful();
    }

    public function test_cloud_client_uses_configured_ca_bundle_when_file_exists(): void
    {
        $tempCert = tempnam(sys_get_temp_dir(), 'ca_');
        $this->assertNotFalse($tempCert);

        try {
            config([
                'whatsapp.ca_bundle' => $tempCert,
                'whatsapp.test_account.waba_id' => '112233445566',
                'whatsapp.test_account.phone_number_id' => '987654321005',
                'whatsapp.test_account.access_token' => 'EAAG_ca_token',
            ]);

            Http::fake([
                'https://graph.facebook.com/*' => Http::response([
                    'id' => '987654321005',
                    'display_phone_number' => '+1 555 019 9999',
                    'verified_name' => 'Clinic CA Test',
                ], 200),
            ]);

            $user = User::factory()->create();
            $business = Business::factory()->create();
            $business->users()->attach($user->id, ['role' => BusinessRole::Owner->value]);

            $this->actingAs($user);

            Livewire::test(AccountsManager::class)
                ->call('connectWithMeta')
                ->assertHasNoErrors()
                ->assertSee('+1 555 019 9999');
        } finally {
            @unlink($tempCert);
        }
    }

    public function test_connecting_same_phone_number_id_from_another_business_does_not_overwrite_existing_owner(): void
    {
        config([
            'whatsapp.test_account.waba_id' => '112233445566',
            'whatsapp.test_account.phone_number_id' => '987654321099',
            'whatsapp.test_account.access_token' => 'EAAG_shared_token',
        ]);

        Http::fake();

        $firstBusiness = Business::factory()->create(['name' => 'Clinic One']);
        WhatsAppAccount::factory()->create([
            'business_id' => $firstBusiness->id,
            'phone_number_id' => '987654321099',
        ]);

        $secondOwner = User::factory()->create();
        $secondBusiness = Business::factory()->create(['name' => 'Clinic Two']);
        $secondBusiness->users()->attach($secondOwner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($secondOwner);

        Livewire::test(AccountsManager::class)
            ->call('connectWithMeta')
            ->assertSee('already connected to another workspace');

        $this->assertDatabaseHas('whatsapp_accounts', [
            'phone_number_id' => '987654321099',
            'business_id' => $firstBusiness->id,
        ]);
        Http::assertNothingSent();
    }

    public function test_local_dev_mode_allows_reassigning_the_shared_sandbox_test_number_between_workspaces(): void
    {
        app()->detectEnvironment(fn (): string => 'local');

        try {
            config([
                'whatsapp.test_account.waba_id' => '112233445566',
                'whatsapp.test_account.phone_number_id' => '987654321099',
                'whatsapp.test_account.access_token' => 'EAAG_shared_token',
                'whatsapp.allow_local_test_reassign' => true,
            ]);

            Http::fake([
                'https://graph.facebook.com/*' => Http::response([
                    'id' => '987654321099',
                    'display_phone_number' => '+1 555-010-2020',
                    'verified_name' => 'Sandbox Dev Clinic',
                    'quality_rating' => 'GREEN',
                ], 200),
            ]);

            $firstBusiness = Business::factory()->create(['name' => 'Dev Clinic One']);
            WhatsAppAccount::factory()->create([
                'business_id' => $firstBusiness->id,
                'phone_number_id' => '987654321099',
            ]);

            $secondOwner = User::factory()->create();
            $secondBusiness = Business::factory()->create(['name' => 'Dev Clinic Two']);
            $secondBusiness->users()->attach($secondOwner->id, ['role' => BusinessRole::Owner->value]);

            $this->actingAs($secondOwner);

            Livewire::test(AccountsManager::class)
                ->call('connectWithMeta')
                ->assertSee('WhatsApp channel connected (+1 555-010-2020).');

            $this->assertDatabaseHas('whatsapp_accounts', [
                'phone_number_id' => '987654321099',
                'business_id' => $secondBusiness->id,
            ]);
            $this->assertSame(1, WhatsAppAccount::query()->where('phone_number_id', '987654321099')->count());
        } finally {
            app()->detectEnvironment(fn (): string => 'testing');
        }
    }
}
