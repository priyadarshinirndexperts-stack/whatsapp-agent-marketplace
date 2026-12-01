<?php

namespace App\Livewire\Marketplace;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('My Agents')]
class InstalledAgentsDashboard extends Component
{
    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Activate a paused or testing agent if prerequisites are satisfied.
     */
    public function activate(int $agentId, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;

        $business = $this->requireAuthorizedBusiness();
        $agent = $business->installedAgents()
            ->with(['template', 'whatsappAccount', 'knowledgeSources.approvedVersion'])
            ->findOrFail($agentId);

        // Custom agents have their own go-live checks.
        if ($agent->isCustom()) {
            $this->redirectRoute('agents.custom', ['installedAgent' => $agent->getKey(), 'step' => 4], navigate: true);

            return;
        }

        if (
            ! $agent->whatsappAccount instanceof WhatsAppAccount
            || $agent->whatsappAccount->status !== WhatsAppAccountStatus::Connected
        ) {
            $this->errorMessage = "{$agent->name} needs a connected WhatsApp channel before activation.";

            return;
        }

        $other = $agent->otherActiveAgentOnSameNumber();

        if ($other !== null) {
            $this->errorMessage = "{$other->name} is already active on this WhatsApp number. Pause it first, because only one agent can answer a number.";

            return;
        }

        $missing = $audit->missingRequiredTypesForAgent($agent);

        if ($missing !== []) {
            $labels = array_map(
                fn (string $type): string => KnowledgeSourceType::tryFrom($type)?->label() ?? ucfirst($type),
                $missing
            );

            $this->errorMessage = "{$agent->name} is missing approved knowledge for: ".implode(', ', $labels).'.';

            return;
        }

        $agent->update([
            'status' => InstalledAgentStatus::Active,
            'onboarding_completed_at' => $agent->onboarding_completed_at ?? now(),
            'activated_at' => now(),
        ]);

        $audit->auditBusiness($business);
        $this->statusMessage = "{$agent->name} is now active.";
    }

    /**
     * Pause a running agent without losing its settings.
     */
    public function pause(int $agentId): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;

        $business = $this->requireAuthorizedBusiness();
        $agent = $business->installedAgents()->findOrFail($agentId);

        $agent->update(['status' => InstalledAgentStatus::Paused]);
        $this->statusMessage = "{$agent->name} has been paused.";
    }

    /**
     * Uninstall an agent from the workspace.
     */
    public function uninstall(int $agentId, KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;

        $business = $this->requireAuthorizedBusiness();
        $agent = $business->installedAgents()->findOrFail($agentId);
        $name = $agent->name;
        $agent->delete();

        $audit->auditBusiness($business);
        $this->statusMessage = "{$name} removed from workspace.";
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        $agents = $business?->installedAgents()
            ->with(['template', 'whatsappAccount'])
            ->withCount([
                'knowledgeSources',
                'knowledgeAlerts as open_alerts_count' => fn ($query) => $query->whereNull('resolved_at'),
            ])
            ->latest('id')
            ->get() ?? collect();

        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        return view('livewire.marketplace.installed-agents-dashboard', [
            'agents' => $agents,
            'canManage' => $canManage,
        ]);
    }

    /**
     * Ensure the current user can manage installed agents.
     */
    private function requireAuthorizedBusiness(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage installed agents.');
        }

        return $business;
    }
}
