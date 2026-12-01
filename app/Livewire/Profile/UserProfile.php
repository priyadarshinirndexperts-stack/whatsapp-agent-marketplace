<?php

namespace App\Livewire\Profile;

use App\Models\Business;
use App\Models\User;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('My Profile & Workspace')]
class UserProfile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $businessName = '';

    public string $industry = 'Healthcare & Clinics';

    public string $timezone = 'UTC';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public ?string $statusMessage = null;

    public function mount(): void
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if ($user instanceof User) {
            $this->name = $user->name;
            $this->email = $user->email;
        }

        if ($business instanceof Business) {
            $this->businessName = $business->name;
            $this->industry = (string) ($business->industry ?: 'General Business');
            $this->timezone = (string) ($business->timezone ?: 'UTC');
        }
    }

    /**
     * Update the signed-in user's name and email address.
     */
    public function saveProfile(): void
    {
        $this->statusMessage = null;
        $user = $this->requireUser();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
        ]);

        $user->update([
            'name' => trim($validated['name']),
            'email' => trim($validated['email']),
        ]);

        $this->statusMessage = 'Profile details updated.';
    }

    /**
     * Update the active workspace's name, industry profile, and timezone (Owner/Admin only).
     */
    public function saveWorkspace(): void
    {
        $this->statusMessage = null;
        $user = $this->requireUser();
        $business = $user->currentBusiness();

        if (! $business instanceof Business || ! $user->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to update workspace details.');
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

        $this->statusMessage = 'Workspace details updated.';
    }

    /**
     * Update the signed-in user's account password.
     */
    public function changePassword(): void
    {
        $this->statusMessage = null;
        $user = $this->requireUser();

        $validated = $this->validate([
            'newPassword' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $user->password = Hash::make($validated['newPassword']);
        $user->must_change_password = false;
        $user->save();

        $this->reset(['newPassword', 'newPassword_confirmation']);
        $this->statusMessage = 'Password updated successfully.';
    }

    public function render(): View
    {
        $user = Auth::user();
        $activeBusiness = $user?->currentBusiness();
        $role = ($user instanceof User && $activeBusiness instanceof Business)
            ? $user->roleFor($activeBusiness)
            : null;
        $canManageWorkspace = $user instanceof User
            && $activeBusiness instanceof Business
            && $user->canManageAgentsFor($activeBusiness);
        $workspaces = $user instanceof User
            ? $user->businesses()->orderBy('businesses.id')->get()
            : collect();

        return view('livewire.profile.user-profile', [
            'user' => $user,
            'activeBusiness' => $activeBusiness,
            'role' => $role,
            'canManageWorkspace' => $canManageWorkspace,
            'workspaces' => $workspaces,
            'mustChangePassword' => (bool) $user?->must_change_password,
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

    private function requireUser(): User
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
