<?php

namespace App\Livewire\KnowledgeHub;

use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Jobs\BuildKnowledgeFromWebsiteJob;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Domains\KnowledgeHub\Services\DocumentTextExtractor;
use App\Domains\KnowledgeHub\Services\EmbeddingClient;
use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\KnowledgeHub\Services\KnowledgeImporter;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Business Knowledge Hub')]
class KnowledgeManager extends Component
{
    use WithFileUploads;

    public string $entryMode = 'import';

    public ?int $editingSourceId = null;

    public string $type = 'faq';

    public string $title = '';

    public string $content = '';

    public bool $isShared = true;

    public bool $approveImmediately = true;

    public mixed $importFile = null;

    public string $importJson = '';

    public string $importDefaultType = 'faq';

    public bool $importApproveImmediately = false;

    public string $importUrl = '';

    public string $importUrlType = 'website';

    public bool $importUrlApprove = false;

    public ?int $historySourceId = null;

    public ?string $statusMessage = null;

    /**
     * Save a new knowledge source or append a new version to an existing one.
     */
    public function saveSource(KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;

        $business = $this->requireAuthorizedBusiness();
        $user = Auth::user();

        $validated = $this->validate([
            'type' => ['required', 'string', Rule::enum(KnowledgeSourceType::class)],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'min:10'],
        ]);

        DB::transaction(function () use ($business, $user, $validated): void {
            $isNew = $this->editingSourceId === null;

            if ($this->editingSourceId !== null) {
                $source = $business->knowledgeSources()->findOrFail($this->editingSourceId);
                $source->update([
                    'type' => KnowledgeSourceType::from($validated['type']),
                    'title' => $validated['title'],
                    'is_shared' => $this->isShared,
                    'last_verified_at' => $this->approveImmediately ? now() : $source->last_verified_at,
                ]);

                $nextVersion = ((int) $source->versions()->max('version')) + 1;
            } else {
                $source = KnowledgeSource::query()->create([
                    'business_id' => $business->getKey(),
                    'type' => KnowledgeSourceType::from($validated['type']),
                    'title' => $validated['title'],
                    'is_shared' => $this->isShared,
                    'last_verified_at' => $this->approveImmediately ? now() : null,
                ]);

                $nextVersion = 1;
            }

            KnowledgeVersion::query()->create([
                'knowledge_source_id' => $source->getKey(),
                'version' => $nextVersion,
                'content' => $validated['content'],
                'metadata' => [],
                'is_approved' => $this->approveImmediately,
                'approved_by' => $this->approveImmediately ? $user?->getKey() : null,
                'approved_at' => $this->approveImmediately ? now() : null,
            ]);

            if ($isNew && $this->isShared) {
                $this->linkToAgents($business, [$source->getKey()]);
            }
        });

        $audit->auditBusiness($business);

        $wasEditing = $this->editingSourceId !== null;
        $this->resetForm();
        $this->statusMessage = $wasEditing
            ? 'New knowledge version saved.'
            : 'Knowledge source created.';
    }

    /**
     * Load an existing knowledge source into the editor to create a new version.
     */
    public function startEditing(int $sourceId): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();

        $source = $business->knowledgeSources()->with('latestVersion')->findOrFail($sourceId);

        $this->entryMode = 'single';
        $this->editingSourceId = $source->getKey();
        $this->type = $source->type->value;
        $this->title = $source->title;
        $this->content = (string) ($source->latestVersion?->content ?? '');
        $this->isShared = $source->is_shared;
    }

    /**
     * Switch between uploading data, typing one entry, and importing from a website.
     */
    public function setEntryMode(string $mode): void
    {
        $this->entryMode = in_array($mode, ['single', 'import', 'website'], true) ? $mode : 'import';
        $this->resetErrorBag();
    }

    /**
     * Populate the JSON box with a ready-to-edit sample template.
     */
    public function loadSampleImport(): void
    {
        $this->entryMode = 'import';
        $this->importJson = (string) json_encode([
            [
                'type' => 'faq',
                'question' => 'What are your clinic hours?',
                'answer' => 'We are open Monday to Saturday from 9:00 AM to 6:00 PM.',
            ],
            [
                'type' => 'service',
                'title' => 'General Consultation Fee',
                'content' => 'General checkup consultation costs $40 and lasts 20 minutes.',
            ],
            [
                'type' => 'policy',
                'title' => 'Rescheduling Policy',
                'content' => 'Appointments can be rescheduled up to 2 hours before the scheduled slot.',
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Import knowledge from an uploaded CSV, JSON, or text file, or pasted data.
     */
    public function importBulk(KnowledgeImporter $importer, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();
        $user = Auth::user();

        $validated = $this->validate([
            'importDefaultType' => ['required', 'string', Rule::enum(KnowledgeSourceType::class)],
            'importFile' => ['nullable', 'file', 'extensions:json,csv,txt,docx', 'max:5120'],
            'importJson' => ['nullable', 'string', 'max:200000'],
        ]);

        $fileName = $this->importFile?->getClientOriginalName();
        try {
            $rawContent = $this->importFile !== null
                ? app(DocumentTextExtractor::class)->extract($this->importFile->getRealPath(), (string) $fileName, (string) $this->importFile->get())
                : (string) ($validated['importJson'] ?? '');

            $summary = $importer->importUpload(
                business: $business,
                actor: $user,
                rawInput: $rawContent,
                fileName: $fileName,
                defaultType: KnowledgeSourceType::from($validated['importDefaultType']),
                approveImmediately: $this->importApproveImmediately,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('importJson', $exception->getMessage());

            return;
        }

        $this->linkToAgents($business, $summary['source_ids']);
        $audit->auditBusiness($business);

        $this->importFile = null;
        $this->importJson = '';

        $skippedText = $summary['skipped'] > 0 ? " ({$summary['skipped']} invalid rows skipped)" : '';
        $nextStep = $this->importApproveImmediately ? '' : ' Review and approve them so your agent can use them.';
        $this->statusMessage = "Imported {$summary['imported']} knowledge entries{$skippedText}.{$nextStep}";
    }

    /**
     * Import from a website. Normal addresses are read page by page in the background and drafted by AI;
     * JSON feeds (WordPress, Shopify) are imported directly.
     */
    public function importFromWebsite(
        KnowledgeImporter $importer,
        KnowledgeAuditService $audit,
        WebsiteIntegrationService $websiteIntegrations,
    ): void {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();

        $url = trim($this->importUrl);

        if ($url !== '' && preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $url) !== 1) {
            $this->importUrl = "https://{$url}";
        }

        $validated = $this->validate([
            'importUrl' => ['required', 'url', 'max:255'],
            'importUrlType' => ['required', 'string', Rule::enum(KnowledgeSourceType::class)],
            'importUrlApprove' => ['boolean'],
        ]);

        $isFeed = preg_match('/wp-json|\.json($|\?)/i', $validated['importUrl']) === 1;

        try {
            if ($isFeed) {
                $summary = $importer->importFromUrl(
                    business: $business,
                    actor: Auth::user(),
                    url: $validated['importUrl'],
                    defaultType: KnowledgeSourceType::from($validated['importUrlType']),
                    approveImmediately: $this->importUrlApprove,
                );
            } else {
                $websiteIntegrations->validateWebhookUrl($validated['importUrl']);
            }
        } catch (InvalidArgumentException $exception) {
            $this->addError('importUrl', $exception->getMessage());

            return;
        }

        if ($isFeed) {
            $audit->auditBusiness($business);
            $this->importUrl = '';
            $stateLabel = $this->importUrlApprove ? 'approved' : 'saved as draft for approval';
            $this->statusMessage = "Imported {$summary['imported']} website entry(s) ({$stateLabel}).";

            return;
        }

        $this->startWebsiteImport($business, $validated['importUrl']);
    }

    /**
     * Read only the pages the latest website import could not process.
     */
    public function retryFailedPages(): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();
        $previous = $this->latestWebsiteImport($business);

        if ($previous?->failed_pages) {
            $this->startWebsiteImport($business, $previous->url, $previous->failed_pages);
        }
    }

    /**
     * Approve every imported draft waiting for review.
     */
    public function approveAllDrafts(KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();

        $drafts = $this->importedDrafts($business)->get();

        DB::transaction(function () use ($drafts): void {
            foreach ($drafts as $draft) {
                $draft->update(['is_approved' => true, 'approved_by' => Auth::id(), 'approved_at' => now()]);
                $draft->source->update(['last_verified_at' => now()]);
            }
        });

        $audit->auditBusiness($business);
        $this->statusMessage = "{$drafts->count()} entries approved for live agents.";
    }

    /**
     * @param  array<int, string>|null  $retryUrls
     */
    private function startWebsiteImport(Business $business, string $url, ?array $retryUrls = null): void
    {
        if ($this->latestWebsiteImport($business)?->status->isRunning()) {
            $this->addError('importUrl', 'We are still reading your website. Please wait for it to finish.');

            return;
        }

        $import = WebsiteKnowledgeImport::query()->create([
            'business_id' => $business->getKey(),
            'requested_by' => Auth::id(),
            'url' => $url,
            'retry_urls' => $retryUrls,
            'status' => WebsiteImportStatus::Queued,
        ]);

        $this->importUrl = $url;

        BuildKnowledgeFromWebsiteJob::dispatch($import);
    }

    /**
     * Most recent website import started from the Knowledge Hub.
     */
    private function latestWebsiteImport(Business $business): ?WebsiteKnowledgeImport
    {
        return WebsiteKnowledgeImport::query()
            ->where('business_id', $business->getKey())
            ->whereNull('installed_agent_id')
            ->latest('id')
            ->first();
    }

    /**
     * Unapproved imported versions in this workspace.
     */
    private function importedDrafts(Business $business): Builder
    {
        return KnowledgeVersion::query()
            ->with('source')
            ->whereHas('source', fn ($query) => $query->where('business_id', $business->getKey()))
            ->where('is_approved', false)
            ->where('metadata->imported', true);
    }

    /**
     * @param  array<int, int>  $sourceIds
     */
    private function linkToAgents(Business $business, array $sourceIds): void
    {
        foreach ($business->installedAgents()->whereNotNull('agent_template_id')->get() as $agent) {
            $agent->knowledgeSources()->syncWithoutDetaching($sourceIds);
        }
    }

    /**
     * Reset the form back to create mode.
     */
    public function cancelEditing(): void
    {
        $this->resetForm();
    }

    /**
     * Approve a pending knowledge version so live agents can use it.
     */
    public function approveVersion(int $versionId, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();
        $user = Auth::user();

        $version = KnowledgeVersion::query()
            ->whereHas('source', fn ($query) => $query->where('business_id', $business->getKey()))
            ->findOrFail($versionId);

        $version->update([
            'is_approved' => true,
            'approved_by' => $user?->getKey(),
            'approved_at' => now(),
        ]);

        $version->source->update(['last_verified_at' => now()]);

        $audit->auditBusiness($business);
        $this->statusMessage = "Version {$version->version} approved for live agents.";
    }

    /**
     * Mark a knowledge source as freshly verified without altering its content.
     */
    public function markVerified(int $sourceId, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();

        $source = $business->knowledgeSources()->findOrFail($sourceId);
        $source->update(['last_verified_at' => now()]);

        $audit->auditBusiness($business);
        $this->statusMessage = "\"{$source->title}\" marked as verified.";
    }

    /**
     * Toggle version history view for a knowledge source.
     */
    public function toggleHistory(int $sourceId): void
    {
        $this->historySourceId = $this->historySourceId === $sourceId ? null : $sourceId;
    }

    /**
     * Delete a knowledge source from the business Knowledge Hub.
     */
    public function deleteSource(int $sourceId, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $business = $this->requireAuthorizedBusiness();

        $source = $business->knowledgeSources()->findOrFail($sourceId);
        $source->delete();

        $audit->auditBusiness($business);
        $this->statusMessage = 'Knowledge source removed.';
    }

    public function render(KnowledgeAuditService $audit): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if ($business instanceof Business) {
            $audit->auditBusiness($business);
        }

        $sources = $business?->knowledgeSources()
            ->with(['latestVersion', 'approvedVersion', 'versions.approver'])
            ->latest('id')
            ->get() ?? collect();

        $alerts = $business?->knowledgeAlerts()
            ->whereNull('resolved_at')
            ->latest('id')
            ->get() ?? collect();

        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        return view('livewire.knowledge-hub.knowledge-manager', [
            'sources' => $sources,
            'alerts' => $alerts,
            'canManage' => $canManage,
            'websiteImport' => $business instanceof Business ? $this->latestWebsiteImport($business) : null,
            'draftCount' => $business instanceof Business ? $this->importedDrafts($business)->count() : 0,
            'searchByMeaning' => app(EmbeddingClient::class)->isConfigured(),
        ]);
    }

    /**
     * Ensure the user is authorized to edit Knowledge Hub items.
     */
    private function requireAuthorizedBusiness(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage the Business Knowledge Hub.');
        }

        return $business;
    }

    /**
     * Reset editor fields to their defaults.
     */
    private function resetForm(): void
    {
        if ($this->editingSourceId !== null) {
            $this->entryMode = 'import';
        }

        $this->editingSourceId = null;
        $this->type = 'faq';
        $this->title = '';
        $this->content = '';
        $this->isShared = true;
        $this->approveImmediately = true;
    }
}
