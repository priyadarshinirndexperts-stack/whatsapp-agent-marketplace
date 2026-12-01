<?php

namespace App\Livewire;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Services\IndustryDashboardProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Workspace Dashboard')]
class Dashboard extends Component
{
    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $role = ($user && $business) ? $user->roleFor($business) : null;
        $canManageSetup = ($user && $business) ? $user->canManageAgentsFor($business) : false;

        $profile = IndustryDashboardProfile::forIndustry($business?->industry);

        $primaryAccount = $business?->whatsappAccounts()
            ->where('status', WhatsAppAccountStatus::Connected)
            ->latest('id')
            ->first()
            ?? $business?->whatsappAccounts()->latest('id')->first();

        $installedAgentsCount = $business?->installedAgents()->count() ?? 0;
        $activeAgentsCount = $business?->installedAgents()
            ->where('status', InstalledAgentStatus::Active)
            ->count() ?? 0;
        $knowledgeCount = $business?->knowledgeSources()->count() ?? 0;
        $openAlertsCount = $business?->knowledgeAlerts()
            ->whereNull('resolved_at')
            ->count() ?? 0;

        $conversationsCount = $business?->conversations()->count() ?? 0;
        $aiConversationsCount = $business?->conversations()
            ->where('handling_mode', ConversationHandlingMode::Ai->value)
            ->count() ?? 0;
        $handoverConversationsCount = $business?->conversations()
            ->where('handling_mode', ConversationHandlingMode::Human->value)
            ->count() ?? 0;
        $recentConversations = $business?->conversations()
            ->with('contact')
            ->latest('last_message_at')
            ->limit(5)
            ->get() ?? collect();

        $recommendedTemplates = collect();

        if ($business !== null) {
            $recommendedTemplates = AgentTemplate::query()
                ->where('is_active', true)
                ->where('industry', $business->industry)
                ->orderByDesc('is_featured')
                ->limit(3)
                ->get();
        }

        if ($recommendedTemplates->isEmpty()) {
            $recommendedTemplates = AgentTemplate::query()
                ->where('is_active', true)
                ->orderByDesc('is_featured')
                ->limit(3)
                ->get();
        }

        return view('livewire.dashboard', [
            'user' => $user,
            'business' => $business,
            'role' => $role,
            'canManageSetup' => $canManageSetup,
            'profile' => $profile,
            'primaryAccount' => $primaryAccount,
            'isWhatsAppConnected' => $primaryAccount?->status === WhatsAppAccountStatus::Connected,
            'installedAgentsCount' => $installedAgentsCount,
            'activeAgentsCount' => $activeAgentsCount,
            'knowledgeCount' => $knowledgeCount,
            'openAlertsCount' => $openAlertsCount,
            'conversationsCount' => $conversationsCount,
            'aiConversationsCount' => $aiConversationsCount,
            'handoverConversationsCount' => $handoverConversationsCount,
            'recentConversations' => $recentConversations,
            'recommendedTemplates' => $recommendedTemplates,
        ]);
    }
}
