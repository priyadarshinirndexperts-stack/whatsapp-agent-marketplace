<?php

namespace App\Livewire\Templates;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Enums\MetaTemplateStatus;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\Inbox\Services\MessageTemplateLibraryService;
use App\Domains\Inbox\Services\MetaTemplateSubmissionService;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Message Templates')]
class MessageTemplatesManager extends Component
{
    public string $categoryFilter = 'all';

    public string $search = '';

    public string $importIndustry = 'General Business';

    public bool $showEditor = false;

    public ?int $editingTemplateId = null;

    public string $name = '';

    public string $category = MessageTemplateCategory::QuickReply->value;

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

            if (in_array($business->industry, $library->availableIndustries(), true)) {
                $this->importIndustry = (string) $business->industry;
            }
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
     * Open an empty editor form to create a custom message template.
     */
    public function startCreate(): void
    {
        $this->requireManager();
        $this->resetEditor();
        $this->showEditor = true;
        $this->statusMessage = null;
    }

    /**
     * Load an existing workspace template into the customization editor.
     */
    public function startEdit(int $templateId): void
    {
        $business = $this->requireManager();
        $template = $business->messageTemplates()->findOrFail($templateId);

        $this->editingTemplateId = $template->getKey();
        $this->name = $template->name;
        $this->category = $template->category->value;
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
     * Save a new custom template or update an existing workspace template.
     */
    public function saveTemplate(): void
    {
        $business = $this->requireManager();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(MessageTemplateCategory::class)],
            'language' => ['required', 'string', 'max:20'],
            'body' => ['required', 'string', 'max:2000'],
            'isActive' => ['boolean'],
        ]);

        $attributes = [
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'language' => trim($validated['language']) ?: 'en_US',
            'body' => trim($validated['body']),
            'is_active' => (bool) $validated['isActive'],
        ];

        if ($this->editingTemplateId !== null) {
            $template = $business->messageTemplates()->findOrFail($this->editingTemplateId);
            $template->update([...$attributes, ...$this->metaStateAfterEdit($template, $attributes)]);
            $this->statusMessage = "Template \"{$template->name}\" updated.";
        } else {
            $template = $business->messageTemplates()->create([
                ...$attributes,
                'industry' => $business->industry,
                'is_prebuilt' => false,
            ]);
            $this->statusMessage = "Template \"{$template->name}\" created.";
        }

        $this->resetEditor();
    }

    /**
     * Send a WhatsApp template to Meta for approval, or resubmit it after a rejection.
     */
    public function submitToMeta(int $templateId, MetaTemplateSubmissionService $submissions): void
    {
        $business = $this->requireManager();
        $template = $business->messageTemplates()->findOrFail($templateId);

        if (! $template->requiresMetaApproval()) {
            return;
        }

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
        $template = $business->messageTemplates()->findOrFail($templateId);
        $status = $submissions->refreshStatus($template);

        $this->statusMessage = $status !== null
            ? "\"{$template->name}\": {$status->label()}."
            : "\"{$template->name}\" has not been sent to Meta yet.";
    }

    /**
     * Toggle whether a template is active for team use.
     */
    public function toggleActive(int $templateId): void
    {
        $business = $this->requireManager();
        $template = $business->messageTemplates()->findOrFail($templateId);
        $template->update(['is_active' => ! $template->is_active]);

        $this->statusMessage = $template->is_active
            ? "Template \"{$template->name}\" enabled."
            : "Template \"{$template->name}\" paused.";
    }

    /**
     * Duplicate an existing template as a customizable copy.
     */
    public function duplicateTemplate(int $templateId): void
    {
        $business = $this->requireManager();
        $source = $business->messageTemplates()->findOrFail($templateId);

        $copy = $business->messageTemplates()->create([
            'name' => $source->name.' (Copy)',
            'category' => $source->category,
            'industry' => $source->industry,
            'language' => $source->language,
            'body' => $source->body,
            'is_active' => true,
            'is_prebuilt' => false,
        ]);

        $this->statusMessage = "Created copy \"{$copy->name}\".";
    }

    /**
     * Delete a template from the workspace library.
     */
    public function deleteTemplate(int $templateId): void
    {
        $business = $this->requireManager();
        $template = $business->messageTemplates()->findOrFail($templateId);
        $name = $template->name;
        $template->delete();

        if ($this->editingTemplateId === $templateId) {
            $this->resetEditor();
        }

        $this->statusMessage = "Template \"{$name}\" removed.";
    }

    /**
     * Import missing starter templates from the selected industry starter pack.
     */
    public function importStarterPack(MessageTemplateLibraryService $library): void
    {
        $business = $this->requireManager();
        $added = $library->importIndustryPack($business, $this->importIndustry);

        $this->statusMessage = $added > 0
            ? "Imported {$added} starter template(s) for {$this->importIndustry}."
            : "All {$this->importIndustry} starter templates are already in your library.";
    }

    /**
     * Apply a Website Greeting template directly to the workspace WhatsApp chat button.
     */
    public function applyWidgetGreeting(int $templateId, WebsiteIntegrationService $websiteService): void
    {
        $business = $this->requireManager();
        $template = $business->messageTemplates()->findOrFail($templateId);

        $websiteService->updateWebsiteSettings($business, [
            'widget_greeting' => $template->body,
        ]);

        $this->statusMessage = "Applied \"{$template->name}\" as your Website WhatsApp button welcome message.";
    }

    public function render(MessageTemplateLibraryService $library): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        $templates = collect();
        $counts = [
            'all' => 0,
            MessageTemplateCategory::QuickReply->value => 0,
            MessageTemplateCategory::WhatsAppTemplate->value => 0,
            MessageTemplateCategory::WidgetGreeting->value => 0,
        ];

        if ($business instanceof Business) {
            $counts['all'] = $business->messageTemplates()->count();

            foreach (MessageTemplateCategory::cases() as $case) {
                $counts[$case->value] = $business->messageTemplates()
                    ->where('category', $case->value)
                    ->count();
            }

            $query = $business->messageTemplates()
                ->orderByDesc('is_active')
                ->latest('id');

            if ($this->categoryFilter !== 'all') {
                $query->where('category', $this->categoryFilter);
            }

            $term = trim($this->search);

            if ($term !== '') {
                $query->where(function ($subQuery) use ($term): void {
                    $subQuery->where('name', 'like', "%{$term}%")
                        ->orWhere('body', 'like', "%{$term}%")
                        ->orWhere('industry', 'like', "%{$term}%");
                });
            }

            $templates = $query->get();
        }

        return view('livewire.templates.message-templates-manager', [
            'business' => $business,
            'canManage' => $canManage,
            'templates' => $templates,
            'counts' => $counts,
            'industries' => $library->availableIndustries(),
            'categories' => MessageTemplateCategory::cases(),
        ]);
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
     * @param  array{name: string, category: string, language: string, body: string, is_active: bool}  $attributes
     * @return array<string, mixed>
     */
    private function metaStateAfterEdit(MessageTemplate $template, array $attributes): array
    {
        if ($template->meta_status === null) {
            return [];
        }

        if ($attributes['name'] !== $template->name || $attributes['language'] !== $template->language) {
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
        $this->category = MessageTemplateCategory::QuickReply->value;
        $this->language = 'en_US';
        $this->body = '';
        $this->isActive = true;
        $this->resetValidation();
    }
}
