<?php

namespace App\Livewire\WhatsApp;

use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('WhatsApp Channel')]
class AccountsManager extends Component
{
    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Connect the business's WhatsApp channel using the platform's Meta onboarding or sandbox line.
     */
    public function connectWithMeta(WhatsAppCloudClient $client): void
    {
        $this->resetFeedback();

        $business = $this->requireAuthorizedBusiness();

        $wabaId = trim((string) config('whatsapp.test_account.waba_id'));
        $phoneNumberId = trim((string) config('whatsapp.test_account.phone_number_id'));
        $accessToken = trim((string) config('whatsapp.test_account.access_token'));

        if ($wabaId === '' || $phoneNumberId === '' || $accessToken === '') {
            $this->errorMessage = 'WhatsApp onboarding is not enabled on this environment yet. Please contact your platform administrator.';

            return;
        }

        try {
            $account = $client->connectManagedLine(
                business: $business,
                wabaId: $wabaId,
                phoneNumberId: $phoneNumberId,
                accessToken: $accessToken,
                source: 'one_click_connect',
            );

            $display = $account->display_phone_number ?? $account->verified_name ?? 'your WhatsApp number';
            $this->statusMessage = "WhatsApp channel connected ({$display}).";
        } catch (Throwable $exception) {
            $this->errorMessage = $client->describeConnectionError($exception);
        }
    }

    /**
     * Complete multi-client Meta Embedded Signup OAuth flow from the browser popup.
     */
    public function completeEmbeddedSignup(
        WhatsAppCloudClient $client,
        string $code,
        string $wabaId,
        string $phoneNumberId,
    ): void {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        if (trim($code) === '' || trim($wabaId) === '' || trim($phoneNumberId) === '') {
            $this->errorMessage = 'Incomplete Meta signup response. Please try connecting again and complete all steps.';

            return;
        }

        try {
            $account = $client->completeEmbeddedSignup($business, $code, $wabaId, $phoneNumberId);
            $display = $account->display_phone_number ?? $account->verified_name ?? 'your WhatsApp number';
            $this->statusMessage = "WhatsApp channel connected ({$display}).";
        } catch (Throwable $exception) {
            $this->errorMessage = $client->describeConnectionError($exception);
        }
    }

    /**
     * Disconnect a connected WhatsApp number from this business workspace.
     */
    public function disconnectAccount(int $accountId): void
    {
        $this->resetFeedback();

        $business = $this->requireAuthorizedBusiness();
        $account = $business->whatsappAccounts()->findOrFail($accountId);
        $account->delete();

        $this->statusMessage = 'WhatsApp channel disconnected.';
    }

    public function render(WhatsAppCloudClient $client): View
    {
        $business = $this->resolveBusiness();
        $accounts = $business?->whatsappAccounts()->latest('id')->get() ?? collect();

        $canManage = $business instanceof Business && (Auth::user()?->canManageWhatsAppFor($business) ?? false);
        $embedded = $client->embeddedSignupConfig();

        return view('livewire.whats-app.accounts-manager', [
            'business' => $business,
            'accounts' => $accounts,
            'canManage' => $canManage,
            'embeddedSignupEnabled' => $embedded['enabled'],
            'metaAppId' => $embedded['app_id'],
            'embeddedSignupConfigId' => $embedded['config_id'],
            'graphApiVersion' => $embedded['api_version'],
        ]);
    }

    /**
     * Resolve the current authenticated user's active business.
     */
    private function resolveBusiness(): ?Business
    {
        return Auth::user()?->currentBusiness();
    }

    /**
     * Ensure the current user has permission to manage WhatsApp connections.
     */
    private function requireAuthorizedBusiness(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageWhatsAppFor($business)) {
            abort(403, 'You do not have permission to manage the WhatsApp channel for this workspace.');
        }

        return $business;
    }

    /**
     * Clear transient alert banners.
     */
    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}
