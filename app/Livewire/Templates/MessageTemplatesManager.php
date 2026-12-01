<?php

namespace App\Livewire\Templates;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Enums\MetaTemplateStatus;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\Inbox\Services\MessageTemplateLibraryService;
use App\Domains\Inbox\Services\MetaTemplateSubmissionService;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('Message Templates')]
class MessageTemplatesManager extends Component
{
    public string $statusFilter = 'all';

    public string $search = '';

    public bool $showEditor = false;

    public ?int $editingTemplateId = null;

    public string $name = '';

    public string $metaCategory = 'UTILITY';

    public string $language = 'en_US';

    public string $body = '';

    public bool $isActive = true;

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(MessageTemplateLibraryService $library): void
    {
        $business = Auth::user()?->currentBusiness();

        if ($business instanceof Business) {
            $library->ensureStarterTemplatesForBusiness($business);
        }
    }

    /**
     * Clear the previous error banner before each new interaction.
     */
    public function hydrate(): void
    {
        $this->errorMessage = null;
    }

    /**
     * Open an empty editor form to create a custom Meta template.
     */
    public function startCreate(): void
    {
        $this->requireManager();
        $this->resetEditor();
        $this->showEditor = true;
        $this->statusMessage = null;
    }

    /**
     * Load an existing Meta template into the editor.
     */
    public function startEdit(int $templateId): void
    {
        $business = $this->requireManager();
        $template = $this->findMetaTemplate($business, $templateId);

        $this->editingTemplateId = $template->getKey();
        $this->name = $template->name;
        $this->metaCategory = strtoupper((string) ($template->meta_category ?: 'UTILITY'));
        $this->language = $template->language;
        $this->body = $template->body;
        $this->isActive = $template->is_active;
        $this->showEditor = true;
        $this->statusMessage = null;
    }

    /**
     * Cancel creating or editing a template.
     */
    public function cancelEditor(): void
    {
        $this->resetEditor();
    }

    /**
     * Save a new custom Meta template or update an existing one.
     */
    public function saveTemplate(MetaTemplateSubmissionService $submissions, bool $requestVerification = false): void
    {
        $business = $this->requireManager();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'metaCategory' => ['required', 'string', Rule::in(['UTILITY', 'MARKETING', 'AUTHENTICATION'])],
            'language' => ['required', 'string', 'max:20'],
            'body' => ['required', 'string', 'max:2000'],
            'isActive' => ['boolean'],
        ], [
            'name.regex' => 'Use lowercase letters, numbers, and underscores only (for example: appointment_reminder).',
        ]);

        $attributes = [
            'name' => trim($validated['name']),
            'category' => MessageTemplateCategory::WhatsAppTemplate->value,
            'meta_category' => $validated['metaCategory'],
            'language' => trim($validated['language']) ?: 'en_US',
            'body' => trim($validated['body']),
            'is_active' => (bool) $validated['isActive'],
        ];

        if ($this->editingTemplateId !== null) {
            $template = $this->findMetaTemplate($business, $this->editingTemplateId);
            $template->update([...$attributes, ...$this->metaStateAfterEdit($template, $attributes)]);
            $savedLabel = "Template \"{$template->name}\" updated.";
        } else {
            $template = $business->messageTemplates()->create([
                ...$attributes,
                'industry' => $business->industry,
                'is_prebuilt' => false,
            ]);
            $savedLabel = "Template \"{$template->name}\" created.";
        }

        $this->resetEditor();

        if (! $requestVerification) {
            $this->statusMessage = $savedLabel;

            return;
        }

        if ($submissions->submit($template) === MetaTemplateStatus::Failed) {
            $this->errorMessage = "\"{$template->name}\" was saved, but Meta verification could not be requested: {$template->fresh()?->meta_rejection_reason}";

            return;
        }

        $this->statusMessage = "\"{$template->name}\" saved and sent to Meta for verification.";
    }

    /**
     * Save the template and immediately send it to Meta for verification.
     */
    public function saveAndSubmitToMeta(MetaTemplateSubmissionService $submissions): void
    {
        $this->saveTemplate($submissions, requestVerification: true);
    }

    /**
     * Send a WhatsApp template to Meta for verification, or resubmit it after a rejection.
     */
    public function submitToMeta(int $templateId, MetaTemplateSubmissionService $submissions): void
    {
        $business = $this->requireManager();
        $template = $this->findMetaTemplate($business, $templateId);

        $this->statusMessage = null;
        $this->errorMessage = null;

        if ($submissions->submit($template) === MetaTemplateStatus::Failed) {
            $this->errorMessage = "\"{$template->name}\" was not sent: {$template->fresh()?->meta_rejection_reason}";

            return;
        }

        $this->statusMessage = "\"{$template->name}\" sent to Meta. Approval usually takes a few minutes and can take up to 24 hours.";
    }

    /**
     * Fetch the latest review status for a submitted template from Meta.
     */
    public function refreshMetaStatus(int $templateId, MetaTemplateSubmissionService $submissions): void
    {
        $business = $this->requireManager();
        $template = $this->findMetaTemplate($business, $templateId);
        $status = $submissions->refreshStatus($template);

        $this->statusMessage = $status !== null
            ? "\"{$template->name}\": {$status->label()}."
            : "\"{$template->name}\" has not been sent to Meta yet.";
    }

    /**
     * Sync approved and pending templates directly from the connected Meta WhatsApp Business Account.
     */
    public function syncFromMeta(MetaTemplateSubmissionService $submissions): void
    {
        $business = $this->requireManager();
        $this->statusMessage = null;
        $this->errorMessage = null;

        $account = $business->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected->value)
            ->latest('id')
            ->first();

        if (! $account instanceof WhatsAppAccount) {
            $this->errorMessage = 'Connect a WhatsApp number first before syncing templates from Meta.';

            return;
        }

        try {
            $count = $submissions->syncFromAccount($account);
            $this->statusMessage = "Synced {$count} Meta template(s) from your WhatsApp Business Account.";
        } catch (Throwable) {
            $this->errorMessage = 'Could not fetch templates from Meta right now. Please verify your WhatsApp connection.';
        }
    }

    /**
     * Toggle whether a template is active for team use.
     */
    public function toggleActive(int $templateId): void
    {
        $business = $this->requireManager();
        $template = $this->findMetaTemplate($business, $templateId);
        $template->update(['is_active' => ! $template->is_active]);

        $this->statusMessage = $template->is_active
            ? "Template \"{$template->name}\" enabled."
            : "Template \"{$template->name}\" paused.";
    }

    /**
     * Delete a template from the workspace library.
     */
    public function deleteTemplate(int $templateId): void
    {
        $business = $this->requireManager();
        $template = $this->findMetaTemplate($business, $templateId);
        $name = $template->name;
        $template->delete();

        if ($this->editingTemplateId === $templateId) {
            $this->resetEditor();
        }

        $this->statusMessage = "Template \"{$name}\" removed.";
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        $templates = collect();
        $counts = [
            'all' => 0,
            'approved' => 0,
            'pending' => 0,
            'attention' => 0,
        ];

        if ($business instanceof Business) {
            $base = $business->messageTemplates()
                ->where('category', MessageTemplateCategory::WhatsAppTemplate->value);

            $counts['all'] = (clone $base)->count();
            $counts['approved'] = (clone $base)->where('meta_status', MetaTemplateStatus::Approved->value)->count();
            $counts['pending'] = (clone $base)->where('meta_status', MetaTemplateStatus::Pending->value)->count();
            $counts['attention'] = (clone $base)->where(function ($query): void {
                $query->whereNull('meta_status')
                    ->orWhereIn('meta_status', [MetaTemplateStatus::Rejected->value, MetaTemplateStatus::Failed->value]);
            })->count();

            $query = (clone $base)
                ->orderByDesc('is_active')
                ->latest('id');

            if ($this->statusFilter === 'approved') {
                $query->where('meta_status', MetaTemplateStatus::Approved->value);
            } elseif ($this->statusFilter === 'pending') {
                $query->where('meta_status', MetaTemplateStatus::Pending->value);
            } elseif ($this->statusFilter === 'attention') {
                $query->where(function ($subQuery): void {
                    $subQuery->whereNull('meta_status')
                        ->orWhereIn('meta_status', [MetaTemplateStatus::Rejected->value, MetaTemplateStatus::Failed->value]);
                });
            }

            $term = trim($this->search);

            if ($term !== '') {
                $query->where(function ($subQuery) use ($term): void {
                    $subQuery->where('name', 'like', "%{$term}%")
                        ->orWhere('body', 'like', "%{$term}%")
                        ->orWhere('meta_category', 'like', "%{$term}%");
                });
            }

            $templates = $query->get();
        }

        return view('livewire.templates.message-templates-manager', [
            'business' => $business,
            'canManage' => $canManage,
            'templates' => $templates,
            'counts' => $counts,
        ]);
    }

    private function findMetaTemplate(Business $business, int $templateId): MessageTemplate
    {
        return $business->messageTemplates()
            ->where('category', MessageTemplateCategory::WhatsAppTemplate->value)
            ->findOrFail($templateId);
    }

    private function requireManager(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage message templates.');
        }

        return $business;
    }

    /**
     * Work out how an edit affects the template's Meta review state.
     *
     * Renaming or changing the language makes it a different template on Meta's side, so its review
     * state starts over. Editing the text of a submitted template means Meta must review it again.
     *
     * @param  array{name: string, category: string, meta_category: string, language: string, body: string, is_active: bool}  $attributes
     * @return array<string, mixed>
     */
    private function metaStateAfterEdit(MessageTemplate $template, array $attributes): array
    {
        if ($template->meta_status === null) {
            return [];
        }

        if ($attributes['name'] !== $template->name
            || $attributes['language'] !== $template->language
            || $attributes['meta_category'] !== ($template->meta_category ?: 'UTILITY')) {
            return [
                'meta_template_id' => null,
                'meta_status' => null,
                'meta_rejection_reason' => null,
                'meta_submitted_at' => null,
                'meta_status_updated_at' => null,
            ];
        }

        if ($attributes['body'] !== $template->body && ! $template->meta_status->canResubmit()) {
            return [
                'meta_status' => MetaTemplateStatus::Failed,
                'meta_rejection_reason' => 'You edited this template. Send it to Meta again so the new wording can be approved.',
                'meta_status_updated_at' => now(),
            ];
        }

        return [];
    }

    private function resetEditor(): void
    {
        $this->showEditor = false;
        $this->editingTemplateId = null;
        $this->name = '';
        $this->metaCategory = 'UTILITY';
        $this->language = 'en_US';
        $this->body = '';
        $this->isActive = true;
        $this->resetValidation();
    }
}
