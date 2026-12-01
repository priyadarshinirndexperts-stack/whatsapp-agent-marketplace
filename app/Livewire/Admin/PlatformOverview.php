<?php

namespace App\Livewire\Admin;

use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Models\Business;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Admin Platform')]
class PlatformOverview extends Component
{
    public string $tab = 'businesses';

    public string $search = '';

    public ?string $statusMessage = null;

    /**
     * Ensure only platform super admins can access this portal.
     */
    public function mount(): void
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403, 'Platform administrator access required.');
        }

        $this->tab = match (true) {
            request()->routeIs('admin.products') => 'agents',
            request()->routeIs('admin.users') => 'users',
            request()->routeIs('admin.whatsapp') => 'whatsapp',
            default => 'businesses',
        };
    }

    /**
     * Switch active admin inspection tab.
     */
    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['businesses', 'whatsapp', 'agents', 'users'], true)
            ? $tab
            : 'businesses';
    }

    /**
     * Enable or disable a Marketplace agent template across all clients.
     */
    public function toggleTemplateStatus(int $templateId): void
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403);
        }

        $template = AgentTemplate::query()->findOrFail($templateId);
        $template->update(['is_active' => ! $template->is_active]);

        $state = $template->is_active ? 'enabled' : 'disabled';
        $this->statusMessage = "Marketplace template \"{$template->name}\" {$state}.";
    }

    public function render(): View
    {
        $term = trim($this->search);

        $stats = [
            'businesses' => Business::query()->count(),
            'users' => User::query()->count(),
            'whatsapp_connected' => WhatsAppAccount::query()->where('status', WhatsAppAccountStatus::Connected->value)->count(),
            'whatsapp_total' => WhatsAppAccount::query()->count(),
            'agents_active' => InstalledAgent::query()->where('status', InstalledAgentStatus::Active->value)->count(),
            'agents_total' => InstalledAgent::query()->count(),
        ];

        $businesses = Business::query()
            ->with('users')
            ->withCount(['users', 'whatsappAccounts', 'installedAgents', 'knowledgeSources'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = "%{$term}%";
                $query->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('industry', 'like', $like)
                        ->orWhere('slug', 'like', $like);
                });
            })
            ->latest('id')
            ->get();

        $whatsappAccounts = WhatsAppAccount::query()
            ->with('business')
            ->latest('id')
            ->get();

        $installedAgents = InstalledAgent::query()
            ->with(['business.users', 'template', 'whatsappAccount'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = "%{$term}%";
                $query->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhereHas('business', fn ($q) => $q->where('name', 'like', $like))
                        ->orWhereHas('template', fn ($q) => $q->where('name', 'like', $like));
                });
            })
            ->latest('id')
            ->get();

        $templates = AgentTemplate::query()
            ->withCount('installedAgents')
            ->orderBy('industry')
            ->orderBy('name')
            ->get();

        $users = User::query()
            ->with(['businesses.installedAgents.template'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = "%{$term}%";
                $query->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->latest('id')
            ->get();

        return view('livewire.admin.platform-overview', [
            'stats' => $stats,
            'businesses' => $businesses,
            'whatsappAccounts' => $whatsappAccounts,
            'installedAgents' => $installedAgents,
            'templates' => $templates,
            'users' => $users,
        ]);
    }
}
