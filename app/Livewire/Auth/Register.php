<?php

namespace App\Livewire\Auth;

use App\Domains\Marketplace\Models\AgentTemplate;
use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\User;
use App\Services\WorkspaceNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::guest')]
#[Title('Create Workspace')]
class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $businessName = '';

    public string $industry = 'Healthcare & Clinics';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Register a new user and provision their initial business workspace.
     */
    public function register(WorkspaceNotificationService $notifications): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'businessName' => ['required', 'string', 'max:255'],
            'industry' => ['required', 'string', Rule::in($this->registrationIndustries())],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        [$user, $business] = DB::transaction(function () use ($validated): array {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            $baseSlug = Str::slug($validated['businessName']) ?: 'workspace';
            $slug = "{$baseSlug}-".Str::lower(Str::random(4));

            $business = Business::query()->create([
                'name' => $validated['businessName'],
                'slug' => $slug,
                'industry' => $validated['industry'],
                'timezone' => 'UTC',
                'settings' => [],
            ]);

            $business->users()->attach($user->getKey(), [
                'role' => BusinessRole::Owner->value,
            ]);

            return [$user, $business];
        });

        Auth::login($user);
        session()->regenerate();
        session(['current_business_id' => $business->getKey()]);

        $notifications->notifyPlatformAdmins(
            category: 'platform_registration',
            title: "New client registered: {$business->name}",
            body: "{$user->name} ({$user->email}) created a {$business->industry} workspace.",
            url: route('admin.overview'),
            business: $business,
        );

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.auth.register', [
            'industries' => $this->registrationIndustries(),
        ]);
    }

    /**
     * Industries a new workspace can choose: those with installable agents, or the launch pair before templates are seeded.
     *
     * @return array<int, string>
     */
    private function registrationIndustries(): array
    {
        return AgentTemplate::activeIndustries() ?: ['Healthcare & Clinics', 'Real Estate'];
    }
}
