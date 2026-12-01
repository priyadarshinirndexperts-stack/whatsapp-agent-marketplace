<?php

namespace App\Services;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\User;
use App\Notifications\PlatformAdminAlertNotification;
use App\Notifications\WorkspaceAlertNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class WorkspaceNotificationService
{
    /**
     * Notify workspace operators, admins, and owners about an inbox or booking event.
     */
    public function notifyInboxOperators(
        Business $business,
        string $category,
        string $title,
        string $body,
        string $url,
        string $severity = 'info',
    ): void {
        $this->notifyRoles(
            business: $business,
            roles: [
                BusinessRole::Owner->value,
                BusinessRole::Admin->value,
                BusinessRole::Operator->value,
            ],
            category: $category,
            title: $title,
            body: $body,
            url: $url,
            severity: $severity,
        );
    }

    /**
     * Notify workspace admins and owners about setup or knowledge alerts.
     */
    public function notifyAgentManagers(
        Business $business,
        string $category,
        string $title,
        string $body,
        string $url,
        string $severity = 'warning',
    ): void {
        $this->notifyRoles(
            business: $business,
            roles: [
                BusinessRole::Owner->value,
                BusinessRole::Admin->value,
            ],
            category: $category,
            title: $title,
            body: $body,
            url: $url,
            severity: $severity,
        );
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function notifyRoles(
        Business $business,
        array $roles,
        string $category,
        string $title,
        string $body,
        string $url,
        string $severity,
    ): void {
        try {
            $recipients = $business->users()
                ->wherePivotIn('role', $roles)
                ->get();

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send(
                $recipients,
                new WorkspaceAlertNotification(
                    businessId: $business->getKey(),
                    category: $category,
                    title: Str::limit(trim($title), 140, ''),
                    body: Str::limit(trim($body), 240, ''),
                    url: $url,
                    severity: $severity,
                ),
            );
        } catch (Throwable $exception) {
            Log::warning('Failed sending workspace push notification', [
                'business_id' => $business->getKey(),
                'category' => $category,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Notify platform administrators about SaaS account, user, or product events.
     */
    public function notifyPlatformAdmins(
        string $category,
        string $title,
        string $body,
        string $url,
        ?Business $business = null,
        string $severity = 'info',
    ): void {
        try {
            $admins = User::query()
                ->where('is_super_admin', true)
                ->get();

            if ($admins->isEmpty()) {
                return;
            }

            Notification::send(
                $admins,
                new PlatformAdminAlertNotification(
                    businessId: $business?->getKey(),
                    category: $category,
                    title: Str::limit(trim($title), 140, ''),
                    body: Str::limit(trim($body), 240, ''),
                    url: $url,
                    severity: $severity,
                ),
            );
        } catch (Throwable $exception) {
            Log::warning('Failed sending platform admin notification', [
                'business_id' => $business?->getKey(),
                'category' => $category,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
