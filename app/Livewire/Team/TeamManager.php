<?php

namespace App\Livewire\Team;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Team & Roles')]
class TeamManager extends Component
{
    public string $inviteName = '';

    public string $inviteEmail = '';

    public string $inviteRole = BusinessRole::Operator->value;

    public ?string $temporaryPassword = null;

    public ?string $invitedEmail = null;

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    /**
     * Add an existing user or create a new staff account inside the active business workspace.
     */
    public function inviteMember(): void
    {
        $this->resetFeedback();
        [$business, $actor, $actorRole] = $this->requireAuthorizedBusiness();

        $allowedRoles = $this->assignableRolesFor($actorRole);

        $validated = $this->validate([
            'inviteName' => ['required', 'string', 'max:120'],
            'inviteEmail' => ['required', 'email', 'max:255'],
            'inviteRole' => ['required', 'string', 'in:'.implode(',', $allowedRoles)],
        ]);

        $email = Str::lower(trim($validated['inviteEmail']));
        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser instanceof User && $business->users()->whereKey($existingUser->getKey())->exists()) {
            $this->addError('inviteEmail', 'This user is already a member of this workspace.');

            return;
        }

        $generatedPassword = null;

        DB::transaction(function () use ($business, $validated, $email, $existingUser, &$generatedPassword): void {
            if ($existingUser instanceof User) {
                $member = $existingUser;
            } else {
                $generatedPassword = Str::password(14);
                $member = User::query()->create([
                    'name' => trim($validated['inviteName']),
                    'email' => $email,
                    'password' => $generatedPassword,
                ]);
            }

            $business->users()->attach($member->getKey(), [
                'role' => $validated['inviteRole'],
            ]);
        });

        $this->temporaryPassword = $generatedPassword;
        $this->invitedEmail = $email;
        $this->inviteName = '';
        $this->inviteEmail = '';
        $this->inviteRole = BusinessRole::Operator->value;

        $this->statusMessage = $generatedPassword !== null
            ? "Staff member {$email} created and added to {$business->name}."
            : "{$email} added to {$business->name}.";
    }

    /**
     * Update a team member's role inside the workspace while protecting owner invariants.
     */
    public function updateRole(int $userId, string $role): void
    {
        $this->resetFeedback();
        [$business, $actor, $actorRole] = $this->requireAuthorizedBusiness();

        $nextRole = BusinessRole::tryFrom($role);

        if (! $nextRole instanceof BusinessRole || ! in_array($nextRole->value, $this->assignableRolesFor($actorRole), true)) {
            $this->errorMessage = 'You do not have permission to assign that role.';

            return;
        }

        $member = $business->users()->whereKey($userId)->firstOrFail();
        $currentRole = BusinessRole::tryFrom((string) $member->pivot->role);

        if ($currentRole === BusinessRole::Owner && $actorRole !== BusinessRole::Owner) {
            $this->errorMessage = 'Only a workspace Owner can change another Owner\'s role.';

            return;
        }

        if ($currentRole === BusinessRole::Owner && $nextRole !== BusinessRole::Owner) {
            $ownerCount = $business->users()->wherePivot('role', BusinessRole::Owner->value)->count();

            if ($ownerCount <= 1) {
                $this->errorMessage = 'A workspace must keep at least one Owner.';

                return;
            }
        }

        $business->users()->updateExistingPivot($member->getKey(), ['role' => $nextRole->value]);
        $this->statusMessage = "Updated {$member->name}'s role to {$nextRole->label()}.";
    }

    /**
     * Remove a staff member from the active workspace.
     */
    public function removeMember(int $userId): void
    {
        $this->resetFeedback();
        [$business, $actor, $actorRole] = $this->requireAuthorizedBusiness();

        if ($userId === $actor->getKey()) {
            $this->errorMessage = 'You cannot remove your own active membership from this screen.';

            return;
        }

        $member = $business->users()->whereKey($userId)->firstOrFail();
        $memberRole = BusinessRole::tryFrom((string) $member->pivot->role);

        if ($memberRole === BusinessRole::Owner && $actorRole !== BusinessRole::Owner) {
            $this->errorMessage = 'Only a workspace Owner can remove another Owner.';

            return;
        }

        if ($memberRole === BusinessRole::Owner) {
            $ownerCount = $business->users()->wherePivot('role', BusinessRole::Owner->value)->count();

            if ($ownerCount <= 1) {
                $this->errorMessage = 'A workspace must keep at least one Owner.';

                return;
            }
        }

        $business->users()->detach($member->getKey());
        $this->statusMessage = "{$member->name} removed from {$business->name}.";
    }

    public function render(): View
    {
        [$business, $actor, $actorRole] = $this->requireAuthorizedBusiness();

        $members = $business->users()
            ->orderBy('name')
            ->get();

        return view('livewire.team.team-manager', [
            'business' => $business,
            'actor' => $actor,
            'actorRole' => $actorRole,
            'assignableRoles' => $this->assignableRolesFor($actorRole),
            'members' => $members,
        ]);
    }

    /**
     * @return array{0: Business, 1: User, 2: ?BusinessRole}
     */
    private function requireAuthorizedBusiness(): array
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $user instanceof User || ! $business instanceof Business || ! $user->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage team members.');
        }

        return [$business, $user, $user->roleFor($business)];
    }

    /**
     * @return array<int, string>
     */
    private function assignableRolesFor(?BusinessRole $actorRole): array
    {
        if ($actorRole === BusinessRole::Owner) {
            return [
                BusinessRole::Owner->value,
                BusinessRole::Admin->value,
                BusinessRole::Operator->value,
                BusinessRole::Viewer->value,
            ];
        }

        return [
            BusinessRole::Admin->value,
            BusinessRole::Operator->value,
            BusinessRole::Viewer->value,
        ];
    }

    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $this->temporaryPassword = null;
        $this->invitedEmail = null;
    }
}
