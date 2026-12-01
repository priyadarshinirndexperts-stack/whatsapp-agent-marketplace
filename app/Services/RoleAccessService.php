<?php

namespace App\Services;

use App\Enums\BusinessRole;
use App\Models\Business;

class RoleAccessService
{
    public const string PERMISSION_MANAGE_WHATSAPP = 'manage_whatsapp';

    public const string PERMISSION_MANAGE_AGENTS = 'manage_agents';

    public const string PERMISSION_MANAGE_TEAM = 'manage_team';

    public const string PERMISSION_OPERATE_INBOX = 'operate_inbox';

    public const string PERMISSION_VIEW_ANALYTICS = 'view_analytics';

    /**
     * Metadata for every configurable workspace permission.
     *
     * @return array<string, array{label: string, description: string}>
     */
    public function permissionsCatalog(): array
    {
        return [
            self::PERMISSION_MANAGE_WHATSAPP => [
                'label' => 'WhatsApp Channel',
                'description' => 'Connect, disconnect, and inspect WhatsApp Business lines.',
            ],
            self::PERMISSION_MANAGE_AGENTS => [
                'label' => 'Agents, Knowledge & Integrations',
                'description' => 'Install/configure AI agents, edit Knowledge Hub, templates, widget, calendar, and workspace profile.',
            ],
            self::PERMISSION_MANAGE_TEAM => [
                'label' => 'Team & Roles',
                'description' => 'Invite staff members, change member roles, and remove non-owner members.',
            ],
            self::PERMISSION_OPERATE_INBOX => [
                'label' => 'Team Inbox & Bookings',
                'description' => 'Reply in Team Inbox, hand over AI chats, and confirm or cancel bookings/approvals.',
            ],
            self::PERMISSION_VIEW_ANALYTICS => [
                'label' => 'Outcomes Analytics',
                'description' => 'View conversation containment, booking, and agent performance metrics.',
            ],
        ];
    }

    /**
     * Roles whose permissions can be customized (Owner always retains full access).
     *
     * @return array<int, BusinessRole>
     */
    public function configurableRoles(): array
    {
        return [
            BusinessRole::Admin,
            BusinessRole::Operator,
            BusinessRole::Viewer,
        ];
    }

    /**
     * Built-in baseline permissions for each role.
     *
     * @return array<string, array<string, bool>>
     */
    public function builtInDefaults(): array
    {
        $matrix = [];

        foreach (BusinessRole::cases() as $role) {
            $matrix[$role->value] = $this->builtInPermissionsForRole($role);
        }

        return $matrix;
    }

    /**
     * Effective permission matrix for a given business workspace.
     *
     * @return array<string, array<string, bool>>
     */
    public function effectiveMatrixForBusiness(Business $business): array
    {
        $overrides = $business->settings['role_permissions'] ?? [];

        return $this->normalizeMatrix(is_array($overrides) ? $overrides : [], $this->builtInDefaults());
    }

    /**
     * Save per-workspace role permission overrides on the business settings JSON.
     *
     * @param  array<string, array<string, mixed>>  $matrix
     */
    public function saveBusinessMatrix(Business $business, array $matrix): void
    {
        $normalized = $this->normalizeMatrix($matrix, $this->builtInDefaults());
        $settings = is_array($business->settings) ? $business->settings : [];
        $settings['role_permissions'] = $normalized;

        $business->update(['settings' => $settings]);
    }

    /**
     * Remove workspace overrides so the business uses default permissions again.
     */
    public function resetBusinessMatrix(Business $business): void
    {
        $settings = is_array($business->settings) ? $business->settings : [];
        unset($settings['role_permissions']);

        $business->update(['settings' => $settings]);
    }

    /**
     * Determine whether a workspace role has a specific permission in the business context.
     */
    public function allows(?BusinessRole $role, string $permission, ?Business $business = null): bool
    {
        if (! $role instanceof BusinessRole) {
            return false;
        }

        if ($role === BusinessRole::Owner) {
            return true;
        }

        $matrix = $business instanceof Business
            ? $this->effectiveMatrixForBusiness($business)
            : $this->builtInDefaults();

        return (bool) ($matrix[$role->value][$permission] ?? false);
    }

    /**
     * @return array<string, bool>
     */
    private function builtInPermissionsForRole(BusinessRole $role): array
    {
        return [
            self::PERMISSION_MANAGE_WHATSAPP => $role->canManageWhatsApp(),
            self::PERMISSION_MANAGE_AGENTS => $role->canManageAgents(),
            self::PERMISSION_MANAGE_TEAM => $role->canManageAgents(),
            self::PERMISSION_OPERATE_INBOX => $role->canOperateInbox(),
            self::PERMISSION_VIEW_ANALYTICS => true,
        ];
    }

    /**
     * Normalize an untrusted matrix so all roles and permissions contain strict booleans
     * and the Owner role always retains full permissions.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, array<string, bool>>  $fallback
     * @return array<string, array<string, bool>>
     */
    private function normalizeMatrix(array $input, array $fallback): array
    {
        $permissionKeys = array_keys($this->permissionsCatalog());
        $normalized = [];

        foreach (BusinessRole::cases() as $role) {
            foreach ($permissionKeys as $permission) {
                if ($role === BusinessRole::Owner) {
                    $normalized[$role->value][$permission] = true;

                    continue;
                }

                $hasInput = is_array($input[$role->value] ?? null)
                    && array_key_exists($permission, $input[$role->value]);

                $normalized[$role->value][$permission] = $hasInput
                    ? (bool) $input[$role->value][$permission]
                    : (bool) ($fallback[$role->value][$permission] ?? false);
            }
        }

        return $normalized;
    }
}
