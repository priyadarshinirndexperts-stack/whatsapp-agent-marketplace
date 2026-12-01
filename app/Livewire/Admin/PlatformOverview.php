<?php

namespace App\Livewire\Admin;

use App\Domains\AgentRuntime\Models\AgentTaskRun;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Models\Business;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Platform Super Admin')]
class PlatformOverview extends Component
{
    public string $tab = 'businesses';

    public string $search = '';

    public string $googleClientId = '';

    public string $googleClientSecret = '';

    public string $googleRedirectUri = '';

    public ?string $statusMessage = null;

    /**
     * Ensure only platform super admins can access this portal.
     */
    public function mount(): void
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403, 'Platform administrator access required.');
        }

        $this->googleClientId = (string) PlatformSetting::getValue(ExternalCalendarService::SETTING_GOOGLE_CLIENT_ID, '');
        $this->googleRedirectUri = (string) PlatformSetting::getValue(ExternalCalendarService::SETTING_GOOGLE_REDIRECT_URI, '');
    }

    /**
     * Switch active admin inspection tab.
     */
    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['businesses', 'whatsapp', 'agents', 'activity', 'users', 'settings'], true)
            ? $tab
            : 'businesses';
    }

    /**
     * Save platform-wide Google OAuth Client ID & Secret for 1-click Calendar sign-in across workspaces.
     */
    public function saveGoogleOAuthSettings(ExternalCalendarService $calendar): void
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403);
        }

        $this->statusMessage = null;
        $hasExistingSecret = trim((string) PlatformSetting::getValue(ExternalCalendarService::SETTING_GOOGLE_CLIENT_SECRET, '')) !== '';

        $validated = $this->validate([
            'googleClientId' => ['required', 'string', 'max:255'],
            'googleClientSecret' => [$hasExistingSecret ? 'nullable' : 'required', 'string', 'max:255'],
            'googleRedirectUri' => ['nullable', 'url', 'max:500'],
        ]);

        try {
            $calendar->savePlatformGoogleOAuthApp(
                $validated['googleClientId'],
                $validated['googleClientSecret'] ?? null,
                $validated['googleRedirectUri'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('googleClientSecret', $exception->getMessage());

            return;
        }

        $this->googleClientSecret = '';
        $this->statusMessage = 'Platform-wide Google Calendar OAuth credentials saved. All workspaces can now use 1-click Google Calendar sign-in.';
    }

    /**
     * Remove platform-wide Google OAuth credentials from database settings.
     */
    public function clearGoogleOAuthSettings(ExternalCalendarService $calendar): void
    {
        if (! Auth::user()?->isSuperAdmin()) {
            abort(403);
        }

        $calendar->clearPlatformGoogleOAuthApp();
        $this->googleClientId = '';
        $this->googleClientSecret = '';
        $this->googleRedirectUri = '';
        $this->statusMessage = 'Platform-wide Google Calendar OAuth credentials removed.';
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
            'appointments' => Appointment::query()->count(),
            'task_runs' => AgentTaskRun::query()->count(),
            'webhook_events' => WhatsAppWebhookEvent::query()->count(),
        ];

        $businesses = Business::query()
            ->withCount(['users', 'whatsappAccounts', 'installedAgents', 'knowledgeSources', 'appointments'])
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

        $webhookEvents = WhatsAppWebhookEvent::query()
            ->with('whatsappAccount.business')
            ->latest('id')
            ->limit(25)
            ->get();

        $installedAgents = InstalledAgent::query()
            ->with(['business', 'template', 'whatsappAccount'])
            ->latest('id')
            ->get();

        $templates = AgentTemplate::query()
            ->withCount('installedAgents')
            ->orderBy('industry')
            ->orderBy('name')
            ->get();

        $appointments = Appointment::query()
            ->with(['business', 'installedAgent'])
            ->latest('id')
            ->limit(30)
            ->get();

        $taskRuns = AgentTaskRun::query()
            ->with(['business', 'installedAgent'])
            ->latest('id')
            ->limit(30)
            ->get();

        $users = User::query()
            ->with('businesses')
            ->when($term !== '', function ($query) use ($term): void {
                $like = "%{$term}%";
                $query->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->latest('id')
            ->get();

        $platformGoogleSecretSaved = trim((string) PlatformSetting::getValue(ExternalCalendarService::SETTING_GOOGLE_CLIENT_SECRET, '')) !== '';

        return view('livewire.admin.platform-overview', [
            'stats' => $stats,
            'businesses' => $businesses,
            'whatsappAccounts' => $whatsappAccounts,
            'webhookEvents' => $webhookEvents,
            'installedAgents' => $installedAgents,
            'templates' => $templates,
            'appointments' => $appointments,
            'taskRuns' => $taskRuns,
            'users' => $users,
            'platformGoogleSecretSaved' => $platformGoogleSecretSaved,
            'defaultGoogleRedirectUri' => route('integrations.google.callback'),
        ]);
    }
}
