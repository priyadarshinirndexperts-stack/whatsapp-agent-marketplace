<?php

namespace App\Livewire\Integrations;

use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Exceptions\CalendarUnavailableException;
use App\Domains\Integrations\Services\BookingRules;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Models\Business;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Calendar & Integrations')]
class CalendarIntegrations extends Component
{
    public string $icalFeedUrl = '';

    public string $googleClientId = '';

    public string $googleClientSecret = '';

    public bool $showGoogleAppForm = false;

    /** @var array<string, string> */
    public array $googleCalendars = [];

    public string $selectedGoogleCalendar = '';

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $business = Auth::user()?->currentBusiness();

        if ($business instanceof Business) {
            $ical = $business->businessIntegrations()
                ->where('provider', ExternalCalendarService::PROVIDER_ICAL_FEED)
                ->where('status', IntegrationStatus::Connected->value)
                ->first();
            $this->icalFeedUrl = (string) data_get($ical?->settings, 'ical_url', '');

            $google = $business->businessIntegrations()
                ->where('provider', ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR)
                ->first();
            $this->googleClientId = trim((string) data_get($google?->credentials, 'oauth_client_id', ''));
        }
    }

    /**
     * Save workspace-level Google OAuth Client ID & Secret without editing server files.
     */
    public function saveGoogleOAuthApp(ExternalCalendarService $calendar): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $business = $this->requireManager();

        $existingGoogle = $business->businessIntegrations()
            ->where('provider', ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR)
            ->first();
        $hasExistingSecret = trim((string) data_get($existingGoogle?->credentials, 'oauth_client_secret', '')) !== '';

        $validated = $this->validate([
            'googleClientId' => ['required', 'string', 'max:255'],
            'googleClientSecret' => [$hasExistingSecret ? 'nullable' : 'required', 'string', 'max:255'],
        ]);

        try {
            $calendar->saveWorkspaceGoogleOAuthApp(
                $business,
                $validated['googleClientId'],
                $validated['googleClientSecret'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('googleClientSecret', $exception->getMessage());

            return;
        }

        $this->googleClientSecret = '';
        $this->showGoogleAppForm = false;
        $this->statusMessage = 'Google OAuth credentials saved. Click "Connect Google Calendar" to sign in.';
    }

    /**
     * Remove workspace-level Google OAuth app credentials.
     */
    public function clearGoogleOAuthApp(ExternalCalendarService $calendar): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $business = $this->requireManager();

        $calendar->clearWorkspaceGoogleOAuthApp($business);
        $this->googleClientId = '';
        $this->googleClientSecret = '';
        $this->showGoogleAppForm = false;
        $this->statusMessage = 'Workspace Google OAuth credentials cleared.';
    }

    /**
     * Save and validate a private iCal (.ics) calendar feed URL.
     */
    public function saveIcalFeed(ExternalCalendarService $calendar): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $business = $this->requireManager();

        $validated = $this->validate([
            'icalFeedUrl' => ['required', 'url', 'max:500'],
        ]);

        try {
            $calendar->saveIcalFeed($business, $validated['icalFeedUrl']);
        } catch (InvalidArgumentException $exception) {
            $this->addError('icalFeedUrl', $exception->getMessage());

            return;
        }

        $calendar->adoptTimezoneFromIcalFeed($business, $validated['icalFeedUrl']);
        $business->refresh();

        try {
            $busyToday = count($calendar->busyIntervalsForDate($business, now($business->timezone ?: 'UTC')->toDateString()));
        } catch (CalendarUnavailableException) {
            $this->errorMessage = 'The feed was saved, but a connected calendar cannot be read right now. Until it can, booking requests are passed to your team.';

            return;
        }

        $this->statusMessage = "External iCal calendar connected ({$busyToday} busy block(s) detected today).";
    }

    /**
     * Load the calendars on the connected Google account so one can be chosen.
     */
    public function loadGoogleCalendars(ExternalCalendarService $calendar): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $business = $this->requireManager();

        try {
            $this->googleCalendars = $calendar->listGoogleCalendars($business);
        } catch (CalendarUnavailableException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $integration = $business->businessIntegrations()
            ->where('provider', ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR)
            ->first();
        $current = (string) data_get($integration?->settings, 'calendar_id', '');
        $this->selectedGoogleCalendar = array_key_exists($current, $this->googleCalendars)
            ? $current
            : (string) array_key_first($this->googleCalendars);
    }

    /**
     * Save the calendar used for availability checks and new bookings.
     */
    public function saveGoogleCalendarSelection(ExternalCalendarService $calendar): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $business = $this->requireManager();

        try {
            $integration = $calendar->selectGoogleCalendar($business, $this->selectedGoogleCalendar);
        } catch (CalendarUnavailableException|InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->googleCalendars = [];
        $this->statusMessage = 'Bookings now use the "'.data_get($integration->settings, 'calendar_summary').'" calendar.';
    }

    /**
     * Disconnect an external calendar provider from this business workspace.
     */
    public function disconnectCalendar(string $provider, ExternalCalendarService $calendar): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
        $business = $this->requireManager();

        $calendar->disconnectProvider($business, $provider);

        if ($provider === ExternalCalendarService::PROVIDER_ICAL_FEED) {
            $this->icalFeedUrl = '';
        }

        $this->statusMessage = 'External calendar disconnected.';
    }

    public function render(ExternalCalendarService $calendar, BookingRules $bookingRules): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $canManage = $business instanceof Business && ($user?->canManageAgentsFor($business) ?? false);

        $googleRecord = $business?->businessIntegrations()
            ->where('provider', ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR)
            ->first();
        $googleIntegration = $googleRecord?->status === IntegrationStatus::Connected ? $googleRecord : null;
        $icalIntegration = $business?->businessIntegrations()
            ->where('provider', ExternalCalendarService::PROVIDER_ICAL_FEED)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        $oauthConfig = $calendar->resolveGoogleOAuthConfig($business);
        $hasWorkspaceGoogleSecret = trim((string) data_get($googleRecord?->credentials, 'oauth_client_secret', '')) !== '';
        $hasWorkspaceGoogleApp = trim((string) data_get($googleRecord?->credentials, 'oauth_client_id', '')) !== ''
            && $hasWorkspaceGoogleSecret;

        return view('livewire.integrations.calendar-integrations', [
            'business' => $business,
            'canManage' => $canManage,
            'googleOAuthConfigured' => $calendar->isGoogleOAuthConfigured($business),
            'googleOAuthSource' => $oauthConfig['source'],
            'hasWorkspaceGoogleApp' => $hasWorkspaceGoogleApp,
            'hasWorkspaceGoogleSecret' => $hasWorkspaceGoogleSecret,
            'googleRedirectUri' => $calendar->defaultGoogleRedirectUri(),
            'googleIntegration' => $googleIntegration,
            'icalIntegration' => $icalIntegration,
            'hoursStatus' => $business instanceof Business ? $bookingRules->status($business) : null,
            'hasCalendar' => $googleIntegration !== null || $icalIntegration !== null,
        ]);
    }

    private function requireManager(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to manage calendar integrations.');
        }

        return $business;
    }
}
