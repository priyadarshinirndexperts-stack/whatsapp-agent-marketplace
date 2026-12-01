<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\User;
use App\Notifications\WorkspaceAlertNotification;
use App\Services\WorkspaceNotificationService;
use Illuminate\Console\Command;

class SendPushNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:push
        {--business= : Target business ID}
        {--email= : Target user email}
        {--category=ai_handover : Notification category}
        {--severity=urgent : Severity (urgent, warning, info)}
        {--title=AI handover: Staff assistance needed : Notification title}
        {--body=A WhatsApp conversation was handed over to your team. : Notification message}
        {--url= : Target URL when clicked}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a workspace push notification from the command line';

    public function handle(WorkspaceNotificationService $notifications): int
    {
        $category = (string) $this->option('category');
        $severity = (string) $this->option('severity');
        $title = (string) $this->option('title');
        $body = (string) $this->option('body');
        $customUrl = trim((string) $this->option('url'));
        $email = trim((string) $this->option('email'));

        if ($email !== '') {
            $user = User::query()->where('email', $email)->first();

            if (! $user instanceof User) {
                $this->error("No user found with email {$email}.");

                return self::FAILURE;
            }

            $business = $this->resolveBusiness($user);
            $url = $customUrl !== '' ? $customUrl : route('inbox.index');

            $user->notify(new WorkspaceAlertNotification(
                businessId: $business?->getKey() ?? 0,
                category: $category,
                title: $title,
                body: $body,
                url: $url,
                severity: $severity,
            ));

            $this->info("Sent push notification to {$user->email}.");

            return self::SUCCESS;
        }

        $businessId = $this->option('business');
        $businesses = $businessId !== null && $businessId !== ''
            ? Business::query()->whereKey((int) $businessId)->get()
            : Business::query()->whereHas('users')->get();

        if ($businesses->isEmpty()) {
            $this->error('No workspace with users found.');

            return self::FAILURE;
        }

        foreach ($businesses as $business) {
            $url = $customUrl !== '' ? $customUrl : route('inbox.index');
            $notifications->notifyInboxOperators(
                business: $business,
                category: $category,
                title: $title,
                body: $body,
                url: $url,
                severity: $severity,
            );
            $this->info("Dispatched push notification for workspace [{$business->getKey()}] {$business->name}.");
        }

        return self::SUCCESS;
    }

    private function resolveBusiness(User $user): ?Business
    {
        $businessId = $this->option('business');

        if ($businessId !== null && $businessId !== '') {
            return $user->businesses()->whereKey((int) $businessId)->first();
        }

        return $user->businesses()->orderBy('businesses.id')->first();
    }
}
