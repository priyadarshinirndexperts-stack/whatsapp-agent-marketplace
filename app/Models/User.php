<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\BusinessRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    /**
     * Determine whether this user is the platform super admin.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * Businesses this user belongs to.
     */
    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(Business::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Resolve the user's active business workspace.
     */
    public function currentBusiness(): ?Business
    {
        $sessionBusinessId = session('current_business_id');

        if ($sessionBusinessId !== null) {
            $matched = $this->businesses()->whereKey($sessionBusinessId)->first();

            if ($matched instanceof Business) {
                return $matched;
            }
        }

        return $this->businesses()->orderBy('businesses.id')->first();
    }

    /**
     * Resolve the user's role inside a given business.
     */
    public function roleFor(Business $business): ?BusinessRole
    {
        $membership = $this->businesses()->whereKey($business->getKey())->first();

        if (! $membership instanceof Business) {
            return null;
        }

        return BusinessRole::tryFrom((string) $membership->pivot->role);
    }

    /**
     * Determine whether the user can manage WhatsApp connections for the business.
     */
    public function canManageWhatsAppFor(Business $business): bool
    {
        $role = $this->roleFor($business);

        return $role !== null && $role->canManageWhatsApp();
    }

    /**
     * Determine whether the user can install or configure agents and knowledge for the business.
     */
    public function canManageAgentsFor(Business $business): bool
    {
        $role = $this->roleFor($business);

        return $role !== null && $role->canManageAgents();
    }

    /**
     * Determine whether the user can handle inbox conversations and approve bookings.
     */
    public function canOperateInboxFor(Business $business): bool
    {
        $role = $this->roleFor($business);

        return $role !== null && $role->canOperateInbox();
    }
}
