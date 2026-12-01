<?php

namespace App\Livewire\Marketplace;

use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Agent Marketplace')]
class Catalogue extends Component
{
    public string $search = '';

    public string $industry = 'All';

    public ?string $statusMessage = null;

    /**
     * Uninstall all installed copies of a marketplace template from the current workspace.
     */
    public function uninstall(int $templateId, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage installed agents.');
        }

        $agents = $business->installedAgents()
            ->where('agent_template_id', $templateId)
            ->get();

        if ($agents->isEmpty()) {
            return;
        }

        $name = $agents->first()->name;
        $agents->each->delete();

        $audit->auditBusiness($business);
        $this->statusMessage = "{$name} uninstalled from workspace.";
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        $industries = AgentTemplate::activeIndustries();

        $templates = AgentTemplate::query()
            ->where('is_active', true)
            ->when($this->industry !== 'All', function ($query): void {
                $query->where('industry', $this->industry);
            })
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function ($subQuery) use ($term): void {
                    $subQuery->where('name', 'like', $term)
                        ->orWhere('tagline', 'like', $term)
                        ->orWhere('purpose', 'like', $term)
                        ->orWhere('industry', 'like', $term);
                });
            })
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->get();

        $installedTemplateIds = $business?->installedAgents()
            ->pluck('agent_template_id')
            ->all() ?? [];

        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        return view('livewire.marketplace.catalogue', [
            'industries' => $industries,
            'templates' => $templates,
            'installedTemplateIds' => $installedTemplateIds,
            'canManage' => $canManage,
        ]);
    }
}
