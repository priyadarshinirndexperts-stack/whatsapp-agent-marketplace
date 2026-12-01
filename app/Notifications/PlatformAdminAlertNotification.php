<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PlatformAdminAlertNotification extends Notification
{
    public function __construct(
        public ?int $businessId,
        public string $category,
        public string $title,
        public string $body,
        public string $url,
        public string $severity = 'info',
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array{
     *     scope: string,
     *     business_id: ?int,
     *     category: string,
     *     severity: string,
     *     title: string,
     *     body: string,
     *     url: string
     * }
     */
    public function toArray(object $notifiable): array
    {
        return [
            'scope' => 'platform',
            'business_id' => $this->businessId,
            'category' => $this->category,
            'severity' => $this->severity,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ];
    }
}
