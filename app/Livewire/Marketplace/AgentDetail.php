<?php

namespace App\Livewire\Marketplace;

use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Models\Business;
use App\Services\WorkspaceNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Agent Details')]
class AgentDetail extends Component
{
    public AgentTemplate $template;

    public ?string $statusMessage = null;

    /**
     * Mount the marketplace listing for a given slug.
     */
    public function mount(string $slug): void
    {
        $this->template = AgentTemplate::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();
    }

    /**
     * Install the agent into the active business workspace and start guided onboarding.
     */
    public function installAgent(KnowledgeAuditService $audit, WorkspaceNotificationService $notifications): void
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to install agents for this workspace.');
        }

        $installed = DB::transaction(function () use ($business): InstalledAgent {
            $primaryAccountId = $business->whatsappAccounts()
                ->where('status', WhatsAppAccountStatus::Connected)
                ->value('id');

            $installed = InstalledAgent::query()->create([
                'business_id' => $business->getKey(),
                'agent_template_id' => $this->template->getKey(),
                'whatsapp_account_id' => $primaryAccountId,
                'name' => $this->template->name,
                'status' => InstalledAgentStatus::Draft,
                'config' => $this->template->default_config,
            ]);

            $sharedSourceIds = $business->knowledgeSources()
                ->where('is_shared', true)
                ->whereHas('approvedVersion')
                ->pluck('id')
                ->all();

            if ($sharedSourceIds !== []) {
                $installed->knowledgeSources()->sync($sharedSourceIds);
            }

            return $installed;
        });

        $audit->auditBusiness($business);

        $notifications->notifyPlatformAdmins(
            category: 'platform_product_installed',
            title: "Product installed: {$installed->name}",
            body: "{$business->name} installed {$this->template->name}.",
            url: route('admin.products'),
            business: $business,
        );

        $this->redirectRoute('agents.onboarding', ['installedAgent' => $installed->getKey()], navigate: true);
    }

    /**
     * Uninstall installed instances of this agent template from the active workspace.
     */
    public function uninstallAgent(KnowledgeAuditService $audit): void
    {
        $this->statusMessage = null;
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to uninstall agents for this workspace.');
        }

        $agents = $business->installedAgents()
            ->where('agent_template_id', $this->template->getKey())
            ->get();

        if ($agents->isEmpty()) {
            return;
        }

        $agents->each->delete();
        $audit->auditBusiness($business);
        $this->statusMessage = "{$this->template->name} uninstalled from workspace.";
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);
        $isInstalled = $business instanceof Business
            && $business->installedAgents()->where('agent_template_id', $this->template->getKey())->exists();

        return view('livewire.marketplace.agent-detail', [
            'canManage' => $canManage,
            'isInstalled' => $isInstalled,
        ])->title($this->template->name);
    }
}
