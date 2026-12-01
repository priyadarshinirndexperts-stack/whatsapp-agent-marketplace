<?php

namespace App\Livewire\Marketplace;

use App\Domains\Inbox\Services\LeadQualificationService;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Jobs\BuildKnowledgeFromWebsiteJob;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Domains\KnowledgeHub\Services\DocumentTextExtractor;
use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\KnowledgeHub\Services\KnowledgeImporter;
use App\Domains\KnowledgeHub\Services\WebsiteKnowledgeBuilder;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Livewire\Agents\ManagesWebsiteTools;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Title('Agent Setup')]
class OnboardingWizard extends Component
{
    use ManagesWebsiteTools;
    use WithFileUploads;

    public InstalledAgent $installedAgent;

    /** Last step of the wizard: review and activate. */
    public const REVIEW_STEP = 5;

    public int $step = 1;

    public ?int $whatsappAccountId = null;

    /** @var array<int, int> */
    public array $linkedSourceIds = [];

    public string $quickTitle = '';

    public string $quickType = 'service';

    public string $quickContent = '';

    public string $agentName = '';

    public string $tone = 'warm_empathetic';

    /** @var array<int, string> */
    public array $languages = ['English'];

    public string $qualificationQuestionsText = '';

    public bool $escalateMedicalAdvice = true;

    public bool $escalateOnHumanRequest = true;

    public string $escalationContact = 'Coordination Team';

    public bool $answerApprovedFaqs = true;

    public bool $capturePatientEnquiries = true;

    public bool $collectBookingRequest = true;

    public bool $requireStaffApproval = true;

    public bool $qualifyLeads = true;

    public bool $handoverHotLeads = true;

    public string $websiteUrl = '';

    public mixed $uploadFile = null;

    public string $uploadText = '';

    public string $uploadType = 'faq';

    public ?int $editingDraftId = null;

    public string $draftTitle = '';

    public string $draftType = 'service';

    public string $draftContent = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Load the installed agent and populate non-technical setup fields.
     */
    public function mount(InstalledAgent $installedAgent): void
    {
        $business = $this->requireAuthorizedBusiness();

        if ($installedAgent->business_id !== $business->getKey()) {
            abort(404);
        }

        // The template setup wizard does not apply to custom agents.
        abort_if($installedAgent->isCustom(), 404);

        $this->installedAgent = $installedAgent->load(['template', 'knowledgeSources', 'mcpConnection']);
        $config = $this->installedAgent->config ?? [];

        $this->whatsappAccountId = $this->installedAgent->whatsapp_account_id;
        $this->linkedSourceIds = $this->installedAgent->knowledgeSources->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $this->agentName = $this->installedAgent->name;
        $this->tone = (string) ($config['tone'] ?? 'warm_empathetic');
        $this->languages = is_array($config['languages'] ?? null) ? $config['languages'] : ['English'];
        $this->qualificationQuestionsText = implode("\n", is_array($config['qualification_questions'] ?? null) ? $config['qualification_questions'] : []);

        $this->escalateMedicalAdvice = (bool) data_get($config, 'escalation_rules.escalate_medical_advice', true);
        $this->escalateOnHumanRequest = (bool) data_get($config, 'escalation_rules.escalate_on_human_request', true);
        $this->escalationContact = (string) data_get($config, 'escalation_rules.escalation_contact', 'Coordination Team');

        $this->answerApprovedFaqs = (bool) data_get($config, 'permitted_actions.answer_approved_faqs', true);
        $this->capturePatientEnquiries = (bool) data_get($config, 'permitted_actions.capture_patient_enquiries', true);
        $this->collectBookingRequest = (bool) data_get($config, 'permitted_actions.collect_booking_request', true);
        $this->requireStaffApproval = (bool) data_get($config, 'permitted_actions.require_staff_approval_for_confirmations', true);
        $this->qualifyLeads = (bool) data_get($config, 'permitted_actions.qualify_leads', true);
        $this->handoverHotLeads = (bool) data_get($config, 'permitted_actions.handover_hot_leads', true);

        $this->websiteUrl = (string) ($this->latestWebsiteImport($business)?->url ?? '');
        $this->loadWebsiteTools($this->installedAgent);
    }

    /**
     * Start reading the client's website in the background to draft their knowledge entries.
     */
    public function startWebsiteImport(WebsiteIntegrationService $websiteIntegrations): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $this->validate(['websiteUrl' => ['required', 'string', 'max:2048']]);

        $url = trim($this->websiteUrl);

        if (preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $url) !== 1) {
            $url = 'https://'.$url;
        }

        try {
            $websiteIntegrations->validateWebhookUrl($url);
        } catch (InvalidArgumentException) {
            $this->errorMessage = 'Please enter your public website address, for example https://yourbusiness.com.';

            return;
        }

        if ($this->latestWebsiteImport($business)?->status->isRunning()) {
            $this->errorMessage = 'We are still reading your website. Please wait for it to finish.';

            return;
        }

        $import = WebsiteKnowledgeImport::query()->create([
            'business_id' => $business->getKey(),
            'installed_agent_id' => $this->installedAgent->getKey(),
            'requested_by' => Auth::id(),
            'url' => $url,
            'status' => WebsiteImportStatus::Queued,
        ]);

        $this->websiteUrl = $url;

        BuildKnowledgeFromWebsiteJob::dispatch($import);

        $this->refreshWebsiteImport();
    }

    /**
     * Import an uploaded file or pasted data as drafts linked to this agent.
     */
    public function uploadKnowledge(KnowledgeImporter $importer, KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $this->validate([
            'uploadType' => ['required', Rule::enum(KnowledgeSourceType::class)],
            'uploadFile' => ['nullable', 'file', 'extensions:json,csv,txt,docx', 'max:5120'],
            'uploadText' => ['nullable', 'string', 'max:200000'],
        ]);

        try {
            $summary = $importer->importUpload(
                business: $business,
                actor: Auth::user(),
                rawInput: $this->uploadFile !== null
                    ? app(DocumentTextExtractor::class)->extract($this->uploadFile->getRealPath(), (string) $this->uploadFile->getClientOriginalName(), (string) $this->uploadFile->get())
                    : $this->uploadText,
                fileName: $this->uploadFile?->getClientOriginalName(),
                defaultType: KnowledgeSourceType::from($this->uploadType),
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('uploadText', $exception->getMessage());

            return;
        }

        $this->installedAgent->knowledgeSources()->syncWithoutDetaching($summary['source_ids']);
        $this->refreshWebsiteImport();
        $audit->auditBusiness($business);

        $this->uploadFile = null;
        $this->uploadText = '';
        $this->statusMessage = "Imported {$summary['imported']} entries. Review and approve them below.";
    }

    /**
     * Read only the pages the latest import could not process.
     */
    public function retryFailedPages(): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();
        $previous = $this->latestWebsiteImport($business);

        if (! $previous instanceof WebsiteKnowledgeImport || $previous->status->isRunning() || ! $previous->failed_pages) {
            return;
        }

        $import = WebsiteKnowledgeImport::query()->create([
            'business_id' => $business->getKey(),
            'installed_agent_id' => $this->installedAgent->getKey(),
            'requested_by' => Auth::id(),
            'url' => $previous->url,
            'retry_urls' => $previous->failed_pages,
            'status' => WebsiteImportStatus::Queued,
        ]);

        BuildKnowledgeFromWebsiteJob::dispatch($import);

        $this->refreshWebsiteImport();
    }

    /**
     * Pick up entries the background import has linked to this agent (called by polling).
     */
    public function refreshWebsiteImport(): void
    {
        $linkedIds = $this->installedAgent->knowledgeSources()->pluck('knowledge_sources.id')->map(fn ($id): int => (int) $id)->all();

        $this->linkedSourceIds = array_values(array_unique([...$this->linkedSourceIds, ...$linkedIds]));
    }

    /**
     * Approve one drafted website entry so the agent can use it.
     */
    public function approveDraft(int $versionId, KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();
        $version = $this->findDraftVersion($business, $versionId);

        $this->approveVersions($business, collect([$version]));
        $audit->auditBusiness($business);

        $this->statusMessage = "\"{$version->source->title}\" approved.";
    }

    /**
     * Approve every remaining draft from the latest website import.
     */
    public function approveAllDrafts(KnowledgeAuditService $audit, WebsiteKnowledgeBuilder $builder): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();
        $drafts = $builder->pendingDraftsForAgent($business, $this->installedAgent);
        $this->approveVersions($business, $drafts);
        $audit->auditBusiness($business);

        $this->statusMessage = "{$drafts->count()} entries approved and linked to this agent.";
    }

    /**
     * Discard a drafted website entry the client does not want.
     */
    public function discardDraft(int $versionId, KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();
        $version = $this->findDraftVersion($business, $versionId);
        $source = $version->source;

        if ($source->versions()->count() > 1) {
            $version->delete();
        } else {
            $source->delete();
            $this->linkedSourceIds = array_values(array_diff($this->linkedSourceIds, [$source->getKey()]));
        }

        if ($this->editingDraftId === $versionId) {
            $this->cancelDraftEdit();
        }

        $audit->auditBusiness($business);
        $this->statusMessage = "\"{$source->title}\" removed.";
    }

    /**
     * Load a drafted entry into the inline editor.
     */
    public function startEditingDraft(int $versionId): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();
        $version = $this->findDraftVersion($business, $versionId);

        $this->editingDraftId = $version->getKey();
        $this->draftTitle = $version->source->title;
        $this->draftType = $version->source->type->value;
        $this->draftContent = $version->content;
    }

    /**
     * Save edits to a drafted entry and approve it in one step.
     */
    public function saveDraft(KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        if ($this->editingDraftId === null) {
            return;
        }

        $validated = $this->validate([
            'draftTitle' => ['required', 'string', 'max:255'],
            'draftType' => ['required', Rule::enum(KnowledgeSourceType::class)],
            'draftContent' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        $version = $this->findDraftVersion($business, $this->editingDraftId);

        $version->source->update([
            'title' => $validated['draftTitle'],
            'type' => KnowledgeSourceType::from($validated['draftType']),
        ]);
        $version->update(['content' => $validated['draftContent']]);

        $this->approveVersions($business, collect([$version]));
        $audit->auditBusiness($business);

        $this->cancelDraftEdit();
        $this->statusMessage = "\"{$validated['draftTitle']}\" saved and approved.";
    }

    /**
     * Close the inline draft editor without saving.
     */
    public function cancelDraftEdit(): void
    {
        $this->editingDraftId = null;
        $this->draftTitle = '';
        $this->draftType = 'service';
        $this->draftContent = '';
        $this->resetValidation(['draftTitle', 'draftType', 'draftContent']);
    }

    /**
     * Switch wizard step cleanly.
     */
    public function goToStep(int $targetStep): void
    {
        $this->resetFeedback();
        $this->step = max(1, min(self::REVIEW_STEP, $targetStep));
    }

    /**
     * Connect the platform's WhatsApp channel directly from Step 1 if not yet connected.
     */
    public function connectWhatsAppInWizard(WhatsAppCloudClient $client): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $wabaId = trim((string) config('whatsapp.test_account.waba_id'));
        $phoneNumberId = trim((string) config('whatsapp.test_account.phone_number_id'));
        $accessToken = trim((string) config('whatsapp.test_account.access_token'));

        if ($wabaId === '' || $phoneNumberId === '' || $accessToken === '') {
            $this->errorMessage = 'WhatsApp onboarding is not enabled on this environment yet. Contact your administrator.';

            return;
        }

        try {
            $account = $client->connectManagedLine(
                business: $business,
                wabaId: $wabaId,
                phoneNumberId: $phoneNumberId,
                accessToken: $accessToken,
                source: 'wizard_connect',
            );

            $this->whatsappAccountId = $account->getKey();
            $this->installedAgent->update(['whatsapp_account_id' => $account->getKey()]);
            $this->statusMessage = 'WhatsApp channel connected.';
        } catch (Throwable $exception) {
            $this->errorMessage = $client->describeConnectionError($exception);
        }
    }

    /**
     * Complete multi-client Meta Embedded Signup directly inside Step 1 of Onboarding.
     */
    public function completeEmbeddedSignupInWizard(
        WhatsAppCloudClient $client,
        string $code,
        string $wabaId,
        string $phoneNumberId,
    ): void {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        if (trim($code) === '' || trim($wabaId) === '' || trim($phoneNumberId) === '') {
            $this->errorMessage = 'Incomplete Meta signup response. Please try connecting again.';

            return;
        }

        try {
            $account = $client->completeEmbeddedSignup($business, $code, $wabaId, $phoneNumberId);
            $this->whatsappAccountId = $account->getKey();
            $this->installedAgent->update(['whatsapp_account_id' => $account->getKey()]);
            $this->statusMessage = 'WhatsApp channel connected.';
        } catch (Throwable $exception) {
            $this->errorMessage = $client->describeConnectionError($exception);
        }
    }

    /**
     * Save Step 1 WhatsApp channel selection and move to Step 2.
     */
    public function saveChannelAndContinue(): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        if ($this->whatsappAccountId !== null) {
            $ownedAccount = $business->whatsappAccounts()->find($this->whatsappAccountId);

            if (! $ownedAccount instanceof WhatsAppAccount) {
                $this->errorMessage = 'Selected WhatsApp line does not belong to this workspace.';

                return;
            }
        }

        $this->installedAgent->update([
            'whatsapp_account_id' => $this->whatsappAccountId,
        ]);

        $this->step = 2;
    }

    /**
     * Add and approve a quick Knowledge Hub entry right inside onboarding.
     */
    public function addQuickKnowledge(KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();
        $user = Auth::user();

        $validated = $this->validate([
            'quickTitle' => ['required', 'string', 'max:255'],
            'quickType' => ['required', 'string', Rule::enum(KnowledgeSourceType::class)],
            'quickContent' => ['required', 'string', 'min:10'],
        ]);

        $source = DB::transaction(function () use ($business, $user, $validated): KnowledgeSource {
            $source = KnowledgeSource::query()->create([
                'business_id' => $business->getKey(),
                'type' => KnowledgeSourceType::from($validated['quickType']),
                'title' => $validated['quickTitle'],
                'is_shared' => true,
                'last_verified_at' => now(),
            ]);

            KnowledgeVersion::query()->create([
                'knowledge_source_id' => $source->getKey(),
                'version' => 1,
                'content' => $validated['quickContent'],
                'metadata' => ['added_during_onboarding' => true],
                'is_approved' => true,
                'approved_by' => $user?->getKey(),
                'approved_at' => now(),
            ]);

            return $source;
        });

        $this->linkedSourceIds = array_values(array_unique([...$this->linkedSourceIds, $source->getKey()]));
        $this->installedAgent->knowledgeSources()->sync($this->linkedSourceIds);
        $audit->auditBusiness($business);

        $this->quickTitle = '';
        $this->quickContent = '';
        $this->statusMessage = 'Approved knowledge item added and linked to this agent.';
    }

    /**
     * Save Step 2 linked knowledge sources and move to Step 3.
     */
    public function saveKnowledgeAndContinue(KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $allowedIds = $business->knowledgeSources()
            ->whereIn('id', $this->linkedSourceIds)
            ->pluck('id')
            ->all();

        $this->installedAgent->knowledgeSources()->sync($allowedIds);
        $this->linkedSourceIds = array_map('intval', $allowedIds);
        $audit->auditBusiness($business);

        $this->step = 3;
    }

    /**
     * Save Step 3 non-technical agent preferences and move to Step 4, the website tool permissions.
     */
    public function savePreferencesAndContinue(): void
    {
        $this->resetFeedback();
        $this->requireAuthorizedBusiness();

        $validated = $this->validate([
            'agentName' => ['required', 'string', 'max:120'],
            'tone' => ['required', 'string', 'in:warm_empathetic,professional_clear,friendly_concise'],
            'languages' => ['required', 'array', 'min:1'],
            'escalationContact' => ['required', 'string', 'max:120'],
        ]);

        $questions = collect(preg_split('/\r\n|\r|\n/', $this->qualificationQuestionsText) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter(fn (string $line): bool => $line !== '')
            ->values()
            ->all();

        $this->installedAgent->update([
            'name' => $validated['agentName'],
            'config' => [
                'tone' => $validated['tone'],
                'languages' => array_values($validated['languages']),
                'qualification_questions' => $questions,
                'escalation_rules' => [
                    'escalate_medical_advice' => $this->escalateMedicalAdvice,
                    'escalate_on_human_request' => $this->escalateOnHumanRequest,
                    'escalation_contact' => $validated['escalationContact'],
                ],
                'permitted_actions' => [
                    'answer_approved_faqs' => $this->answerApprovedFaqs,
                    'capture_patient_enquiries' => $this->capturePatientEnquiries,
                    'collect_booking_request' => $this->collectBookingRequest,
                    'require_staff_approval_for_confirmations' => $this->requireStaffApproval,
                    'qualify_leads' => $this->qualifyLeads,
                    'handover_hot_leads' => $this->handoverHotLeads,
                ],
            ],
        ]);

        $this->step = 4;
    }

    /**
     * Leave Step 4 (website tool permissions, optional) for the final review.
     */
    public function continueToReview(): void
    {
        $this->resetFeedback();
        $this->requireAuthorizedBusiness();

        $this->step = self::REVIEW_STEP;
    }

    /**
     * Save the agent in Testing mode for internal trial conversations.
     */
    public function saveAsTesting(KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $this->installedAgent->update([
            'status' => InstalledAgentStatus::Testing,
            'onboarding_completed_at' => $this->installedAgent->onboarding_completed_at ?? now(),
        ]);

        $audit->auditBusiness($business);

        $this->redirectRoute('agents.index', navigate: true);
    }

    /**
     * Activate the agent once all onboarding prerequisites are met.
     */
    public function activateAgent(KnowledgeAuditService $audit): void
    {
        $this->resetFeedback();
        $business = $this->requireAuthorizedBusiness();

        $this->installedAgent->refresh()->load(['template', 'whatsappAccount', 'knowledgeSources.approvedVersion']);

        if (
            ! $this->installedAgent->whatsappAccount instanceof WhatsAppAccount
            || $this->installedAgent->whatsappAccount->status !== WhatsAppAccountStatus::Connected
        ) {
            $this->errorMessage = 'Please connect a verified WhatsApp channel in Step 1 before activating.';

            return;
        }

        $other = $this->installedAgent->otherActiveAgentOnSameNumber();

        if ($other !== null) {
            $this->errorMessage = "{$other->name} is already active on this WhatsApp number. Pause it first, because only one agent can answer a number.";

            return;
        }

        $missingKnowledge = $audit->missingRequiredTypesForAgent($this->installedAgent);

        if ($missingKnowledge !== []) {
            $labels = array_map(
                fn (string $type): string => KnowledgeSourceType::tryFrom($type)?->label() ?? ucfirst($type),
                $missingKnowledge
            );

            $this->errorMessage = 'Please add and link approved Business Knowledge for: '.implode(', ', $labels).'.';

            return;
        }

        $this->installedAgent->update([
            'status' => InstalledAgentStatus::Active,
            'onboarding_completed_at' => $this->installedAgent->onboarding_completed_at ?? now(),
            'activated_at' => now(),
        ]);

        $audit->auditBusiness($business);

        $this->redirectRoute('agents.index', navigate: true);
    }

    public function render(KnowledgeAuditService $audit, WhatsAppCloudClient $client, WebsiteKnowledgeBuilder $builder): View
    {
        $business = $this->requireAuthorizedBusiness();
        $websiteImport = $this->latestWebsiteImport($business);

        $this->installedAgent->refresh()->load(['template', 'whatsappAccount', 'knowledgeSources.approvedVersion', 'mcpConnection.tools']);

        $accounts = $business->whatsappAccounts()->latest('id')->get();
        $sources = $business->knowledgeSources()->with('latestVersion', 'approvedVersion')->latest('id')->get();
        $missingTypes = $audit->missingRequiredTypesForAgent($this->installedAgent);

        $hasConnectedChannel = $this->installedAgent->whatsappAccount?->status === WhatsAppAccountStatus::Connected;
        $embedded = $client->embeddedSignupConfig();

        return view('livewire.marketplace.onboarding-wizard', [
            'accounts' => $accounts,
            'sources' => $sources,
            'missingTypes' => $missingTypes,
            'hasConnectedChannel' => $hasConnectedChannel,
            'isRealEstateAgent' => $this->installedAgent->template?->industry === LeadQualificationService::INDUSTRY,
            'canActivate' => $hasConnectedChannel && $missingTypes === [],
            'embeddedSignupEnabled' => $embedded['enabled'],
            'metaAppId' => $embedded['app_id'],
            'embeddedSignupConfigId' => $embedded['config_id'],
            'graphApiVersion' => $embedded['api_version'],
            'websiteImport' => $websiteImport,
            'websiteDrafts' => $builder->pendingDraftsForAgent($business, $this->installedAgent),
            'connection' => $this->installedAgent->mcpConnection,
            'toolKinds' => ToolKind::cases(),
        ]);
    }

    protected function websiteToolsAgent(): InstalledAgent
    {
        $this->requireAuthorizedBusiness();

        return $this->installedAgent;
    }

    /**
     * Most recent website import started from this agent's onboarding.
     */
    private function latestWebsiteImport(Business $business): ?WebsiteKnowledgeImport
    {
        return WebsiteKnowledgeImport::query()
            ->where('business_id', $business->getKey())
            ->where('installed_agent_id', $this->installedAgent->getKey())
            ->latest('id')
            ->first();
    }

    /**
     * Find an unapproved draft version that belongs to this workspace.
     */
    private function findDraftVersion(Business $business, int $versionId): KnowledgeVersion
    {
        return KnowledgeVersion::query()
            ->with('source')
            ->whereHas('source', fn ($query) => $query->where('business_id', $business->getKey()))
            ->where('is_approved', false)
            ->findOrFail($versionId);
    }

    /**
     * Approve draft versions and make sure their sources are linked to this agent.
     *
     * @param  Collection<int, KnowledgeVersion>  $versions
     */
    private function approveVersions(Business $business, Collection $versions): void
    {
        if ($versions->isEmpty()) {
            return;
        }

        $userId = Auth::id();

        DB::transaction(function () use ($versions, $userId): void {
            foreach ($versions as $version) {
                $version->update([
                    'is_approved' => true,
                    'approved_by' => $userId,
                    'approved_at' => now(),
                ]);

                $version->source->update(['last_verified_at' => now()]);
            }
        });

        $sourceIds = $versions->map(fn (KnowledgeVersion $version): int => (int) $version->knowledge_source_id)->all();
        $allowedIds = $business->knowledgeSources()->whereIn('id', $sourceIds)->pluck('id')->all();

        $this->installedAgent->knowledgeSources()->syncWithoutDetaching($allowedIds);
        $this->linkedSourceIds = array_values(array_unique([...$this->linkedSourceIds, ...array_map('intval', $allowedIds)]));
    }

    /**
     * Ensure the current user belongs to the workspace and can manage agents.
     */
    private function requireAuthorizedBusiness(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to configure agents in this workspace.');
        }

        return $business;
    }

    /**
     * Clear transient banner messages.
     */
    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }
}
