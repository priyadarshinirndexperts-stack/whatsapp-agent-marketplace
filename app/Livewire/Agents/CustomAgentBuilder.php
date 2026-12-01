<?php

namespace App\Livewire\Agents;

use App\Domains\AgentRuntime\Services\Llm\LlmManager;
use App\Domains\AgentRuntime\Services\Llm\MockClinicLlmDriver;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Jobs\BuildKnowledgeFromWebsiteJob;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Domains\KnowledgeHub\Services\DocumentTextExtractor;
use App\Domains\KnowledgeHub\Services\KnowledgeImporter;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Models\Business;
use App\Services\WorkspaceNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Title('Custom Agent')]
class CustomAgentBuilder extends Component
{
    use ManagesWebsiteTools;
    use WithFileUploads;

    #[Locked]
    public ?int $agentId = null;

    #[Url]
    public int $step = 1;

    public string $name = '';

    public string $instructions = '';

    public ?int $whatsappAccountId = null;

    public mixed $uploadFile = null;

    public string $uploadText = '';

    public string $websiteUrl = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Start a new custom agent, or continue setting up an existing one.
     */
    public function mount(?InstalledAgent $installedAgent = null): void
    {
        $business = $this->requireBusiness();

        if ($installedAgent === null || ! $installedAgent->exists) {
            $this->step = 1;

            return;
        }

        abort_unless($installedAgent->business_id === $business->getKey() && $installedAgent->isCustom(), 404);

        $this->agentId = $installedAgent->getKey();
        $this->name = $installedAgent->name;
        $this->instructions = (string) data_get($installedAgent->config, 'instructions', '');
        $this->whatsappAccountId = $installedAgent->whatsapp_account_id;
        $this->step = max(1, min(4, $this->step));

        $this->websiteUrl = (string) $this->latestWebsiteImport($installedAgent)?->url;

        $this->loadWebsiteTools($installedAgent);
    }

    public function goToStep(int $step): void
    {
        $this->resetFeedback();

        if ($this->agentId !== null) {
            $this->step = max(1, min(4, $step));
        }
    }

    /**
     * Create the blank agent, then continue with connecting its WhatsApp number.
     */
    public function createAgent(WorkspaceNotificationService $notifications): void
    {
        $this->resetFeedback();
        $business = $this->requireBusiness();
        $validated = $this->validateProfile();

        if ($this->agentId !== null) {
            return;
        }

        $agent = InstalledAgent::query()->create([
            'business_id' => $business->getKey(),
            'agent_template_id' => null,
            'name' => $validated['name'],
            'status' => InstalledAgentStatus::Draft,
            'config' => ['instructions' => $validated['instructions']],
        ]);

        $notifications->notifyPlatformAdmins(
            category: 'platform_product_installed',
            title: "Custom agent created: {$agent->name}",
            body: "{$business->name} created a custom agent.",
            url: route('admin.products'),
            business: $business,
        );

        $this->redirectRoute('agents.custom', ['installedAgent' => $agent->getKey()], navigate: true);
    }

    public function saveProfile(): void
    {
        $this->resetFeedback();
        $validated = $this->validateProfile();
        $agent = $this->agent();

        $agent->update([
            'name' => $validated['name'],
            'config' => array_merge((array) $agent->config, ['instructions' => $validated['instructions']]),
        ]);

        $this->statusMessage = 'Agent details saved.';
    }

    /**
     * One-step connection of the configured WhatsApp line when Meta sign-up is not set up.
     */
    public function connectWhatsApp(WhatsAppCloudClient $client): void
    {
        $this->resetFeedback();
        $business = $this->requireBusiness();

        $wabaId = trim((string) config('whatsapp.test_account.waba_id'));
        $phoneNumberId = trim((string) config('whatsapp.test_account.phone_number_id'));
        $accessToken = trim((string) config('whatsapp.test_account.access_token'));

        if ($wabaId === '' || $phoneNumberId === '' || $accessToken === '') {
            $this->errorMessage = 'WhatsApp onboarding is not enabled on this environment yet. Contact your administrator.';

            return;
        }

        try {
            $account = $client->connectManagedLine($business, $wabaId, $phoneNumberId, $accessToken, 'wizard_connect');
            $this->useAccount($account->getKey());
        } catch (Throwable $exception) {
            $this->errorMessage = $client->describeConnectionError($exception);
        }
    }

    /**
     * One-step connection through Meta Embedded Signup.
     */
    public function completeEmbeddedSignup(WhatsAppCloudClient $client, string $code, string $wabaId, string $phoneNumberId): void
    {
        $this->resetFeedback();
        $business = $this->requireBusiness();

        if (trim($code) === '' || trim($wabaId) === '' || trim($phoneNumberId) === '') {
            $this->errorMessage = 'Incomplete Meta signup response. Please try connecting again.';

            return;
        }

        try {
            $this->useAccount($client->completeEmbeddedSignup($business, $code, $wabaId, $phoneNumberId)->getKey());
        } catch (Throwable $exception) {
            $this->errorMessage = $client->describeConnectionError($exception);
        }
    }

    public function saveChannel(): void
    {
        $this->resetFeedback();
        $business = $this->requireBusiness();

        if ($this->whatsappAccountId === null || ! $business->whatsappAccounts()->whereKey($this->whatsappAccountId)->exists()) {
            $this->errorMessage = 'Connect or choose a WhatsApp number first.';

            return;
        }

        $this->useAccount($this->whatsappAccountId);
        $this->step = 2;
    }

    /**
     * Import a document or pasted text for this agent only, as drafts to approve.
     */
    public function uploadKnowledge(KnowledgeImporter $importer, DocumentTextExtractor $extractor): void
    {
        $this->resetFeedback();
        $business = $this->requireBusiness();
        $agent = $this->agent();

        $this->validate([
            'uploadFile' => ['nullable', 'file', 'extensions:docx,json,csv,txt', 'max:5120'],
            'uploadText' => ['nullable', 'string', 'max:200000'],
        ]);

        $fileName = $this->uploadFile?->getClientOriginalName();

        try {
            $summary = $importer->importUpload(
                business: $business,
                actor: Auth::user(),
                rawInput: $this->uploadFile !== null
                    ? $extractor->extract($this->uploadFile->getRealPath(), (string) $fileName, (string) $this->uploadFile->get())
                    : $this->uploadText,
                fileName: $fileName,
                defaultType: KnowledgeSourceType::Document,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('uploadText', $exception->getMessage());

            return;
        }

        // A custom agent's documents are its own, not shared with other agents.
        KnowledgeSource::query()->whereIn('id', $summary['source_ids'])->update(['is_shared' => false]);
        $agent->knowledgeSources()->syncWithoutDetaching($summary['source_ids']);

        $this->uploadFile = null;
        $this->uploadText = '';
        $this->statusMessage = "Imported {$summary['imported']} entries. Approve them so your agent can use them.";
    }

    public function importWebsite(WebsiteIntegrationService $websiteIntegrations): void
    {
        $this->resetFeedback();
        $this->websiteUrl = trim($this->websiteUrl);

        if ($this->websiteUrl !== '' && preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $this->websiteUrl) !== 1) {
            $this->websiteUrl = "https://{$this->websiteUrl}";
        }

        $this->validate(['websiteUrl' => ['required', 'url', 'max:2048']]);

        try {
            $websiteIntegrations->validateWebhookUrl($this->websiteUrl);
        } catch (InvalidArgumentException) {
            $this->addError('websiteUrl', 'Please enter your public website address.');

            return;
        }

        $this->startWebsiteImport($this->websiteUrl);
    }

    /**
     * Read only the pages the latest website import could not process.
     */
    public function retryWebsitePages(): void
    {
        $this->resetFeedback();
        $previous = $this->latestWebsiteImport($this->agent());

        if ($previous?->failed_pages) {
            $this->startWebsiteImport($previous->url, $previous->failed_pages);
        }
    }

    public function approveAllKnowledge(): void
    {
        $this->resetFeedback();
        $sources = $this->agent()->knowledgeSources()->with('latestVersion')->get();
        $approved = 0;

        foreach ($sources as $source) {
            if ($source->latestVersion !== null && ! $source->latestVersion->is_approved) {
                $source->latestVersion->update(['is_approved' => true, 'approved_by' => Auth::id(), 'approved_at' => now()]);
                $source->update(['last_verified_at' => now()]);
                $approved++;
            }
        }

        $this->statusMessage = $approved === 0
            ? 'Every entry was already approved.'
            : "{$approved} ".Str::plural('entry', $approved).' approved. Your agent can use them now.';
    }

    /**
     * Remove an entry from this agent, deleting it when no other agent uses it.
     */
    public function removeKnowledge(int $sourceId): void
    {
        $this->resetFeedback();
        $agent = $this->agent();
        $source = $agent->knowledgeSources()->findOrFail($sourceId);

        $agent->knowledgeSources()->detach($sourceId);

        if (! $source->is_shared && ! $source->installedAgents()->exists()) {
            $source->delete();
        }

        $this->statusMessage = 'Entry removed.';
    }

    /**
     * Put the agent live on its WhatsApp number.
     */
    public function activate(LlmManager $llm): void
    {
        $this->resetFeedback();
        $agent = $this->agent()->load(['whatsappAccount', 'knowledgeSources.approvedVersion', 'mcpConnection.tools']);

        $this->errorMessage = match (true) {
            $agent->whatsappAccount?->status !== WhatsAppAccountStatus::Connected => 'Connect a WhatsApp number in step 1 first.',
            ($other = $agent->otherActiveAgentOnSameNumber()) !== null => "{$other->name} is already active on this WhatsApp number. Pause it first, because only one agent can answer a number.",
            $agent->knowledgeSources->every(fn (KnowledgeSource $source): bool => $source->approvedVersion === null)
                && ! (bool) $agent->mcpConnection?->tools->contains('is_enabled', true) => 'Add and approve some knowledge, or switch on a website tool, before going live.',
            $llm->driver() instanceof MockClinicLlmDriver => 'No AI model is set up on this platform yet. Contact your administrator.',
            default => null,
        };

        if ($this->errorMessage !== null) {
            return;
        }

        $agent->update([
            'status' => InstalledAgentStatus::Active,
            'onboarding_completed_at' => $agent->onboarding_completed_at ?? now(),
            'activated_at' => now(),
        ]);

        $this->statusMessage = "{$agent->name} is live.";
    }

    public function pause(): void
    {
        $this->resetFeedback();
        $this->agent()->update(['status' => InstalledAgentStatus::Paused]);
        $this->statusMessage = 'Agent paused.';
    }

    public function render(WhatsAppCloudClient $client): View
    {
        $business = $this->requireBusiness();
        $agent = $this->agentId !== null
            ? $this->agent()->load(['whatsappAccount', 'knowledgeSources.latestVersion', 'knowledgeSources.approvedVersion', 'mcpConnection.tools'])
            : null;
        $embedded = $client->embeddedSignupConfig();

        return view('livewire.agents.custom-agent-builder', [
            'agent' => $agent,
            'accounts' => $business->whatsappAccounts()->latest('id')->get(),
            'connection' => $agent?->mcpConnection,
            'websiteImportAvailable' => $business->canImportWebsitesForCustomAgents(),
            'websiteImport' => $agent !== null ? $this->latestWebsiteImport($agent) : null,
            'toolKinds' => ToolKind::cases(),
            'isAgentMode' => $agent?->mcpConnection?->status === IntegrationStatus::Connected
                && $agent->mcpConnection->tools->contains('is_enabled', true),
            'embeddedSignupEnabled' => $embedded['enabled'],
            'metaAppId' => $embedded['app_id'],
            'embeddedSignupConfigId' => $embedded['config_id'],
            'graphApiVersion' => $embedded['api_version'],
        ]);
    }

    /**
     * Read a website in the background and add what it says as drafts for this agent only.
     *
     * @param  array<int, string>|null  $retryUrls
     */
    private function startWebsiteImport(string $url, ?array $retryUrls = null): void
    {
        $business = $this->requireBusiness();
        $agent = $this->agent();

        abort_unless($business->canImportWebsitesForCustomAgents(), 403, 'Website import is not available for this workspace.');

        if ($this->latestWebsiteImport($agent)?->status->isRunning()) {
            $this->errorMessage = 'We are still reading your website. Please wait for it to finish.';

            return;
        }

        $import = WebsiteKnowledgeImport::query()->create([
            'business_id' => $business->getKey(),
            'installed_agent_id' => $agent->getKey(),
            'requested_by' => Auth::id(),
            'url' => $url,
            'retry_urls' => $retryUrls,
            'status' => WebsiteImportStatus::Queued,
        ]);

        BuildKnowledgeFromWebsiteJob::dispatch($import);
    }

    private function latestWebsiteImport(InstalledAgent $agent): ?WebsiteKnowledgeImport
    {
        return WebsiteKnowledgeImport::query()
            ->where('business_id', $agent->business_id)
            ->where('installed_agent_id', $agent->getKey())
            ->latest('id')
            ->first();
    }

    /**
     * @return array{name: string, instructions: string}
     */
    private function validateProfile(): array
    {
        return $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'instructions' => ['required', 'string', 'min:10', 'max:4000'],
        ]);
    }

    private function useAccount(int $accountId): void
    {
        $this->whatsappAccountId = $accountId;
        $this->agent()->update(['whatsapp_account_id' => $accountId]);
        $this->statusMessage = 'WhatsApp number connected to this agent.';
    }

    protected function websiteToolsAgent(): InstalledAgent
    {
        return $this->agent();
    }

    private function agent(): InstalledAgent
    {
        return $this->requireBusiness()->installedAgents()->whereNull('agent_template_id')->findOrFail($this->agentId);
    }

    private function requireBusiness(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage agents in this workspace.');
        }

        return $business;
    }

    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}
