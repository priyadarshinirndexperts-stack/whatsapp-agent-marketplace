<?php

namespace App\Livewire\Settings;

use App\Models\Business;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Workspace Settings')]
class WorkspaceSettings extends Component
{
    public string $businessName = '';

    public string $industry = 'Healthcare & Clinics';

    public string $timezone = 'UTC';

    public ?string $statusMessage = null;

    public function mount(): void
    {
        $business = Auth::user()?->currentBusiness();

        if ($business instanceof Business) {
            $this->businessName = $business->name;
            $this->industry = (string) ($business->industry ?: 'General Business');
            $this->timezone = (string) ($business->timezone ?: 'UTC');
        }
    }

    /**
     * Save workspace name, industry profile, and timezone.
     */
    public function saveWorkspace(): void
    {
        $this->statusMessage = null;
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to update workspace settings.');
        }

        $validated = $this->validate([
            'businessName' => ['required', 'string', 'max:255'],
            'industry' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
        ]);

        $business->update([
            'name' => trim($validated['businessName']),
            'industry' => $validated['industry'],
            'timezone' => $validated['timezone'],
        ]);

        $this->statusMessage = 'Workspace settings updated.';
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        return view('livewire.settings.workspace-settings', [
            'business' => $business,
            'canManage' => $canManage,
            'industries' => [
                'Healthcare & Clinics',
                'Real Estate',
                'E-commerce & D2C',
                'Education & Coaching',
                'Hospitality & Travel',
                'Salons, Gyms & Local Services',
                'General Business',
            ],
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }
}
