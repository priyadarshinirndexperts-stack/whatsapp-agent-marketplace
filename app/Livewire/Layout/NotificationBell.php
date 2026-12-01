<?php

namespace App\Livewire\Layout;

use App\Models\Business;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class NotificationBell extends Component
{
    public string $lastCheckedAt = '';

    public function mount(): void
    {
        $this->lastCheckedAt = now()->toIso8601String();
    }

    /**
     * Poll for newly arrived workspace alerts and trigger browser push notifications.
     */
    public function pollNotifications(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $since = $this->lastCheckedAt !== ''
            ? CarbonImmutable::parse($this->lastCheckedAt)
            : now()->subSeconds(15);

        $fresh = $this->workspaceNotifications($user, Auth::user()?->currentBusiness(), unreadOnly: true)
            ->filter(fn (DatabaseNotification $notification): bool => $notification->created_at !== null && $notification->created_at->gte($since))
            ->take(5);

        foreach ($fresh->reverse() as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];

            $this->dispatch(
                'workspace-push-notification',
                id: $notification->id,
                title: (string) ($data['title'] ?? 'Workspace Alert'),
                body: (string) ($data['body'] ?? ''),
                url: (string) ($data['url'] ?? ($user->isSuperAdmin() ? route('admin.overview') : route('dashboard'))),
                category: (string) ($data['category'] ?? 'general'),
                severity: (string) ($data['severity'] ?? 'info'),
            );
        }

        $this->lastCheckedAt = now()->toIso8601String();
    }

    /**
     * Mark a notification as read and navigate to its target screen.
     */
    public function openNotification(string $notificationId): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $notification = $user->notifications()->find($notificationId);

        if (! $notification instanceof DatabaseNotification) {
            return;
        }

        $notification->markAsRead();

        $url = (string) ($notification->data['url'] ?? ($user->isSuperAdmin() ? route('admin.overview') : route('dashboard')));
        $this->redirect($url, navigate: true);
    }

    /**
     * Mark all visible workspace notifications as read.
     */
    public function markAllAsRead(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $ids = $this->workspaceNotifications($user, $user->currentBusiness(), unreadOnly: true)
            ->pluck('id')
            ->all();

        if ($ids !== []) {
            $user->unreadNotifications()->whereIn('id', $ids)->update(['read_at' => now()]);
        }
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        $notifications = $user instanceof User
            ? $this->workspaceNotifications($user, $business, unreadOnly: false)->take(12)->values()
            : collect();

        $unreadCount = $user instanceof User
            ? $this->workspaceNotifications($user, $business, unreadOnly: true)->count()
            : 0;

        return view('livewire.layout.notification-bell', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }

    /**
     * @return Collection<int, DatabaseNotification>
     */
    private function workspaceNotifications(User $user, ?Business $business, bool $unreadOnly): Collection
    {
        $query = $unreadOnly ? $user->unreadNotifications() : $user->notifications();
        $items = $query->latest('created_at')->limit(50)->get();

        $isSuperAdmin = $user->isSuperAdmin();

        return $items
            ->filter(function (DatabaseNotification $notification) use ($business, $isSuperAdmin): bool {
                $scope = (string) ($notification->data['scope'] ?? 'workspace');

                if ($scope === 'platform') {
                    return $isSuperAdmin;
                }

                if (! $business instanceof Business) {
                    return false;
                }

                return (int) ($notification->data['business_id'] ?? 0) === $business->getKey();
            })
            ->values();
    }
}
