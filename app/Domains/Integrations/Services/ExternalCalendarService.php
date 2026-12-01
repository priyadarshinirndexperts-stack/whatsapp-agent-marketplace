<?php

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Exceptions\CalendarUnavailableException;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\BusinessIntegration;
use App\Models\Business;
use App\Models\PlatformSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ExternalCalendarService
{
    public const PROVIDER_GOOGLE_CALENDAR = 'google_calendar';

    public const PROVIDER_ICAL_FEED = 'ical_feed';

    public const SETTING_GOOGLE_CLIENT_ID = 'google_calendar_client_id';

    public const SETTING_GOOGLE_CLIENT_SECRET = 'google_calendar_client_secret';

    public const SETTING_GOOGLE_REDIRECT_URI = 'google_calendar_redirect_uri';

    /** @var array<string, string> Calendar ID => time zone, from the last calendar list. */
    private array $calendarTimezones = [];

    public function __construct(
        private WebsiteIntegrationService $websiteIntegrations,
        private IcalRecurrence $recurrence,
    ) {}

    /**
     * Resolve active Google OAuth app credentials (workspace override -> platform DB -> .env config).
     *
     * @return array{client_id: string, client_secret: string, redirect_uri: string, source: string}
     */
    public function resolveGoogleOAuthConfig(?Business $business = null): array
    {
        $redirectUri = $this->resolveRedirectUri();

        if ($business instanceof Business) {
            $integration = $business->businessIntegrations()
                ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
                ->first();
            $credentials = is_array($integration?->credentials) ? $integration->credentials : [];
            $wsClientId = trim((string) ($credentials['oauth_client_id'] ?? ''));
            $wsClientSecret = trim((string) ($credentials['oauth_client_secret'] ?? ''));

            if ($wsClientId !== '' && $wsClientSecret !== '') {
                return [
                    'client_id' => $wsClientId,
                    'client_secret' => $wsClientSecret,
                    'redirect_uri' => $redirectUri,
                    'source' => 'workspace',
                ];
            }
        }

        $platformClientId = trim((string) PlatformSetting::getValue(self::SETTING_GOOGLE_CLIENT_ID, ''));
        $platformClientSecret = trim((string) PlatformSetting::getValue(self::SETTING_GOOGLE_CLIENT_SECRET, ''));

        if ($platformClientId !== '' && $platformClientSecret !== '') {
            return [
                'client_id' => $platformClientId,
                'client_secret' => $platformClientSecret,
                'redirect_uri' => $redirectUri,
                'source' => 'platform',
            ];
        }

        $configClientId = trim((string) config('services.google_calendar.client_id'));
        $configClientSecret = trim((string) config('services.google_calendar.client_secret'));

        if ($configClientId !== '' && $configClientSecret !== '') {
            return [
                'client_id' => $configClientId,
                'client_secret' => $configClientSecret,
                'redirect_uri' => $redirectUri,
                'source' => 'config',
            ];
        }

        return [
            'client_id' => '',
            'client_secret' => '',
            'redirect_uri' => $redirectUri,
            'source' => 'none',
        ];
    }

    /**
     * Determine whether Google OAuth credentials are configured for a workspace or the platform.
     */
    public function isGoogleOAuthConfigured(?Business $business = null): bool
    {
        $config = $this->resolveGoogleOAuthConfig($business);

        return $config['client_id'] !== '' && $config['client_secret'] !== '';
    }

    /**
     * Return the default Google OAuth callback URI for Cloud Console setup.
     */
    public function defaultGoogleRedirectUri(): string
    {
        return $this->resolveRedirectUri();
    }

    /**
     * Store workspace-specific Google OAuth Client ID & Secret encrypted at rest.
     */
    public function saveWorkspaceGoogleOAuthApp(Business $business, string $clientId, ?string $clientSecret = null): BusinessIntegration
    {
        $cleanId = trim($clientId);
        $cleanSecret = trim((string) $clientSecret);

        $existing = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->first();
        $credentials = is_array($existing?->credentials) ? $existing->credentials : [];

        if ($cleanSecret === '') {
            $cleanSecret = trim((string) ($credentials['oauth_client_secret'] ?? ''));
        }

        if ($cleanId === '' || $cleanSecret === '') {
            throw new InvalidArgumentException('Both Google Client ID and Client Secret are required.');
        }

        $credentials['oauth_client_id'] = $cleanId;
        $credentials['oauth_client_secret'] = $cleanSecret;

        $status = $existing instanceof BusinessIntegration
            ? $existing->status
            : IntegrationStatus::Disconnected;

        return BusinessIntegration::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'provider' => self::PROVIDER_GOOGLE_CALENDAR,
            ],
            [
                'name' => 'Google Calendar',
                'credentials' => $credentials,
                'settings' => is_array($existing?->settings) ? $existing->settings : [],
                'status' => $status,
                'last_checked_at' => $existing?->last_checked_at,
            ]
        );
    }

    /**
     * Remove workspace-specific Google OAuth app credentials without touching tokens unless unconfigured.
     */
    public function clearWorkspaceGoogleOAuthApp(Business $business): void
    {
        $existing = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->first();

        if (! $existing instanceof BusinessIntegration) {
            return;
        }

        $credentials = is_array($existing->credentials) ? $existing->credentials : [];
        unset($credentials['oauth_client_id'], $credentials['oauth_client_secret']);

        if ($credentials === [] && $existing->status !== IntegrationStatus::Connected) {
            $existing->delete();

            return;
        }

        $existing->update(['credentials' => $credentials]);
    }

    /**
     * Save platform-wide Google OAuth app credentials in encrypted database settings.
     */
    public function savePlatformGoogleOAuthApp(string $clientId, ?string $clientSecret = null, ?string $redirectUri = null): void
    {
        $cleanId = trim($clientId);
        $cleanSecret = trim((string) $clientSecret);

        if ($cleanSecret === '') {
            $cleanSecret = trim((string) PlatformSetting::getValue(self::SETTING_GOOGLE_CLIENT_SECRET, ''));
        }

        if ($cleanId === '' || $cleanSecret === '') {
            throw new InvalidArgumentException('Both Google Client ID and Client Secret are required.');
        }

        PlatformSetting::setValue(self::SETTING_GOOGLE_CLIENT_ID, $cleanId);
        PlatformSetting::setValue(self::SETTING_GOOGLE_CLIENT_SECRET, $cleanSecret, true);
        PlatformSetting::setValue(self::SETTING_GOOGLE_REDIRECT_URI, trim((string) $redirectUri));
    }

    /**
     * Clear platform-wide Google OAuth app credentials from database settings.
     */
    public function clearPlatformGoogleOAuthApp(): void
    {
        PlatformSetting::setValue(self::SETTING_GOOGLE_CLIENT_ID, null);
        PlatformSetting::setValue(self::SETTING_GOOGLE_CLIENT_SECRET, null);
        PlatformSetting::setValue(self::SETTING_GOOGLE_REDIRECT_URI, null);
    }

    /**
     * Build the Google OAuth consent screen URL for 2-way Calendar sync.
     */
    public function googleAuthorizationUrl(string $state, ?Business $business = null): string
    {
        $oauth = $this->resolveGoogleOAuthConfig($business);

        $query = http_build_query([
            'client_id' => $oauth['client_id'],
            'redirect_uri' => $oauth['redirect_uri'],
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/calendar.readonly https://www.googleapis.com/auth/calendar.events',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.$query;
    }

    /**
     * Exchange Google authorization code for tokens and connect primary calendar for a business.
     */
    public function completeGoogleOAuth(Business $business, string $code): BusinessIntegration
    {
        $oauth = $this->resolveGoogleOAuthConfig($business);

        $tokenResponse = $this->httpClient()
            ->asForm()
            ->post('https://oauth2.googleapis.com/token', [
                'code' => trim($code),
                'client_id' => $oauth['client_id'],
                'client_secret' => $oauth['client_secret'],
                'redirect_uri' => $oauth['redirect_uri'],
                'grant_type' => 'authorization_code',
            ])
            ->throw()
            ->json() ?? [];

        $accessToken = trim((string) ($tokenResponse['access_token'] ?? ''));
        $refreshToken = trim((string) ($tokenResponse['refresh_token'] ?? ''));
        $expiresIn = max(60, (int) ($tokenResponse['expires_in'] ?? 3600));

        if ($accessToken === '') {
            throw new \RuntimeException('Google did not return an access token.');
        }

        $calendarInfo = $this->httpClient()
            ->withToken($accessToken)
            ->get('https://www.googleapis.com/calendar/v3/calendars/primary')
            ->json() ?? [];

        $this->adoptTimezone($business, $calendarInfo['timeZone'] ?? null);

        $existing = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->first();
        $existingCredentials = is_array($existing?->credentials) ? $existing->credentials : [];

        $credentials = array_filter([
            'oauth_client_id' => $existingCredentials['oauth_client_id'] ?? null,
            'oauth_client_secret' => $existingCredentials['oauth_client_secret'] ?? null,
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken !== '' ? $refreshToken : ($existingCredentials['refresh_token'] ?? null),
            'expires_at' => now()->addSeconds($expiresIn - 30)->toIso8601String(),
        ]);

        return BusinessIntegration::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'provider' => self::PROVIDER_GOOGLE_CALENDAR,
            ],
            [
                'name' => 'Google Calendar',
                'credentials' => $credentials,
                'settings' => $this->calendarSettingsAfterConnect(
                    $accessToken,
                    $existing,
                    (string) ($calendarInfo['summary'] ?? 'Primary Google Calendar'),
                ),
                'status' => IntegrationStatus::Connected,
                'last_checked_at' => now(),
            ]
        );
    }

    public function hasConnectedCalendar(Business $business): bool
    {
        return $business->businessIntegrations()
            ->whereIn('provider', [self::PROVIDER_GOOGLE_CALENDAR, self::PROVIDER_ICAL_FEED])
            ->where('status', IntegrationStatus::Connected->value)
            ->exists();
    }

    /**
     * Use the calendar's own time zone for the workspace, so nobody has to set it.
     */
    private function adoptTimezone(Business $business, mixed $timezone): void
    {
        if (is_string($timezone) && in_array($timezone, \DateTimeZone::listIdentifiers(), true) && $business->timezone !== $timezone) {
            $business->update(['timezone' => $timezone]);
        }
    }

    /**
     * Take the time zone a calendar feed declares, if it declares one.
     */
    public function adoptTimezoneFromIcalFeed(Business $business, string $url): void
    {
        try {
            $this->websiteIntegrations->validateWebhookUrl($url);
            $body = (string) $this->httpClient()->timeout(5)->withoutRedirecting()->get($url)->body();
        } catch (Throwable) {
            return;
        }

        if (preg_match('/^X-WR-TIMEZONE:(.+)$/mi', $body, $match) === 1) {
            $this->adoptTimezone($business, trim($match[1]));
        }
    }

    /**
     * Calendars on the connected Google account that bookings can be written to.
     *
     * @return array<string, string> Calendar ID => display name.
     *
     * @throws CalendarUnavailableException
     */
    public function listGoogleCalendars(Business $business): array
    {
        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        $token = $integration instanceof BusinessIntegration ? $this->validGoogleAccessToken($integration) : null;

        if ($token === null) {
            throw new CalendarUnavailableException('Google Calendar is not connected, or the sign-in has expired. Please reconnect it.');
        }

        $calendars = $this->fetchWritableCalendars($token);

        if ($calendars === []) {
            throw new CalendarUnavailableException('We could not load your calendar list from Google. Please try again.');
        }

        return $calendars;
    }

    /**
     * Choose which Google calendar is checked for busy times and receives confirmed bookings.
     *
     * @throws CalendarUnavailableException
     * @throws InvalidArgumentException
     */
    public function selectGoogleCalendar(Business $business, string $calendarId): BusinessIntegration
    {
        $calendars = $this->listGoogleCalendars($business);

        if (! array_key_exists($calendarId, $calendars)) {
            throw new InvalidArgumentException('Choose one of the calendars on your connected Google account.');
        }

        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->firstOrFail();

        $integration->update([
            'settings' => array_merge((array) $integration->settings, [
                'calendar_id' => $calendarId,
                'calendar_summary' => $calendars[$calendarId],
            ]),
        ]);

        $this->adoptTimezone($business, $this->calendarTimezones[$calendarId] ?? null);

        return $integration;
    }

    /**
     * @return array<string, string>
     */
    private function fetchWritableCalendars(string $accessToken): array
    {
        try {
            $response = $this->httpClient()
                ->withToken($accessToken)
                ->get('https://www.googleapis.com/calendar/v3/users/me/calendarList', [
                    'minAccessRole' => 'writer',
                    'maxResults' => 250,
                ]);
        } catch (ConnectionException) {
            return [];
        }

        $calendars = [];

        foreach ($response->successful() ? (array) $response->json('items') : [] as $item) {
            $id = (string) data_get($item, 'id', '');

            if ($id === '') {
                continue;
            }

            $calendars[$id] = (string) (data_get($item, 'summaryOverride') ?? data_get($item, 'summary') ?? $id);
            $this->calendarTimezones[$id] = (string) data_get($item, 'timeZone', '');
        }

        return $calendars;
    }

    /**
     * @return array{calendar_id: string, calendar_summary: string}
     */
    private function calendarSettingsAfterConnect(string $accessToken, ?BusinessIntegration $existing, string $primarySummary): array
    {
        $previousId = (string) data_get($existing?->settings, 'calendar_id', 'primary');

        if ($previousId !== 'primary') {
            $calendars = $this->fetchWritableCalendars($accessToken);

            if (array_key_exists($previousId, $calendars)) {
                return ['calendar_id' => $previousId, 'calendar_summary' => $calendars[$previousId]];
            }
        }

        return ['calendar_id' => 'primary', 'calendar_summary' => $primarySummary];
    }

    /**
     * Save and validate a private iCal (.ics) feed URL from Google, Outlook, or Apple Calendar.
     */
    public function saveIcalFeed(Business $business, string $url): BusinessIntegration
    {
        $cleanUrl = trim($url);
        $this->websiteIntegrations->validateWebhookUrl($cleanUrl);

        return BusinessIntegration::query()->updateOrCreate(
            [
                'business_id' => $business->getKey(),
                'provider' => self::PROVIDER_ICAL_FEED,
            ],
            [
                'name' => 'External Calendar Feed (iCal)',
                'credentials' => [],
                'settings' => [
                    'ical_url' => $cleanUrl,
                ],
                'status' => IntegrationStatus::Connected,
                'last_checked_at' => now(),
            ]
        );
    }

    /**
     * Disconnect an external calendar integration cleanly.
     */
    public function disconnectProvider(Business $business, string $provider): void
    {
        if ($provider === self::PROVIDER_GOOGLE_CALENDAR) {
            $integration = $business->businessIntegrations()
                ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
                ->first();

            if (! $integration instanceof BusinessIntegration) {
                return;
            }

            $credentials = is_array($integration->credentials) ? $integration->credentials : [];
            $oauthCreds = array_filter([
                'oauth_client_id' => $credentials['oauth_client_id'] ?? null,
                'oauth_client_secret' => $credentials['oauth_client_secret'] ?? null,
            ]);

            if ($oauthCreds !== []) {
                $integration->update([
                    'credentials' => $oauthCreds,
                    'settings' => [],
                    'status' => IntegrationStatus::Disconnected,
                ]);

                return;
            }
        }

        $business->businessIntegrations()
            ->where('provider', $provider)
            ->delete();
    }

    /**
     * Fetch busy time ranges (in local business minutes since midnight) for a YYYY-MM-DD date.
     *
     * @return array<int, array{start_minutes: int, end_minutes: int, summary?: string}>
     *
     * @throws CalendarUnavailableException When a connected calendar cannot be read.
     */
    public function busyIntervalsForDate(Business $business, string $date): array
    {
        $timezone = $business->timezone ?: 'UTC';
        $intervals = [];

        $google = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        if ($google instanceof BusinessIntegration) {
            $intervals = array_merge($intervals, $this->fetchGoogleBusyIntervals($google, $date, $timezone));
        }

        $ical = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_ICAL_FEED)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        if ($ical instanceof BusinessIntegration) {
            $intervals = array_merge($intervals, $this->fetchIcalBusyIntervals($ical, $date, $timezone));
        }

        return $intervals;
    }

    /**
     * Push a new/confirmed appointment onto the business's connected Google Calendar if active.
     */
    public function pushAppointmentToGoogle(Business $business, Appointment $appointment): void
    {
        if ($appointment->external_event_id !== null && $appointment->external_event_id !== '') {
            return;
        }

        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        if (! $integration instanceof BusinessIntegration) {
            return;
        }

        $token = $this->validGoogleAccessToken($integration);

        if ($token === null) {
            return;
        }

        try {
            $timezone = $business->timezone ?: 'UTC';
            $date = $appointment->scheduled_date?->format('Y-m-d') ?? now($timezone)->toDateString();
            $start = CarbonImmutable::parse("{$date} {$appointment->scheduled_time}", $timezone);
            $end = $start->addMinutes(max(15, (int) ($appointment->duration_minutes ?: 30)));
            $calendarId = urlencode((string) data_get($integration->settings, 'calendar_id', 'primary'));

            $response = $this->httpClient()
                ->withToken($token)
                ->post("https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events", [
                    'summary' => "{$appointment->service_name} - {$appointment->patient_name}",
                    'description' => "Ref: {$appointment->reference_code}\nPhone: {$appointment->patient_phone}",
                    'start' => [
                        'dateTime' => $start->toRfc3339String(),
                        'timeZone' => $timezone,
                    ],
                    'end' => [
                        'dateTime' => $end->toRfc3339String(),
                        'timeZone' => $timezone,
                    ],
                ])
                ->throw()
                ->json() ?? [];

            $eventId = trim((string) ($response['id'] ?? ''));

            if ($eventId !== '') {
                $appointment->update(['external_event_id' => $eventId]);
            }
        } catch (Throwable $exception) {
            Log::warning('Failed pushing appointment to Google Calendar', [
                'business_id' => $business->getKey(),
                'appointment_id' => $appointment->getKey(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Add a new event to the connected Google Calendar. Existing events are never changed.
     *
     * Returns false when there is no writable calendar or Google rejects the event.
     */
    public function createGoogleEvent(Business $business, string $summary, string $description, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        $token = $integration instanceof BusinessIntegration ? $this->validGoogleAccessToken($integration) : null;

        if ($token === null) {
            return false;
        }

        try {
            $calendarId = urlencode((string) data_get($integration->settings, 'calendar_id', 'primary'));

            $this->httpClient()
                ->withToken($token)
                ->post("https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events", [
                    'summary' => $summary,
                    'description' => $description,
                    'start' => ['dateTime' => $start->toRfc3339String()],
                    'end' => ['dateTime' => $end->toRfc3339String()],
                ])
                ->throw();

            return true;
        } catch (Throwable $exception) {
            Log::warning('Failed adding a booking to Google Calendar', [
                'business_id' => $business->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Delete a synced Google Calendar event when an appointment is cancelled/rejected.
     */
    public function deleteAppointmentFromGoogle(Business $business, Appointment $appointment): void
    {
        $eventId = trim((string) $appointment->external_event_id);

        if ($eventId === '') {
            return;
        }

        $integration = $business->businessIntegrations()
            ->where('provider', self::PROVIDER_GOOGLE_CALENDAR)
            ->where('status', IntegrationStatus::Connected->value)
            ->first();

        if (! $integration instanceof BusinessIntegration) {
            return;
        }

        $token = $this->validGoogleAccessToken($integration);

        if ($token === null) {
            return;
        }

        try {
            $calendarId = urlencode((string) data_get($integration->settings, 'calendar_id', 'primary'));

            $this->httpClient()
                ->withToken($token)
                ->delete("https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events/".urlencode($eventId));

            $appointment->update(['external_event_id' => null]);
        } catch (Throwable $exception) {
            Log::warning('Failed removing cancelled Google Calendar event', [
                'business_id' => $business->getKey(),
                'appointment_id' => $appointment->getKey(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Query Google Calendar FreeBusy API for busy periods overlapping a given date.
     *
     * @return array<int, array{start_minutes: int, end_minutes: int, summary: string}>
     */
    private function fetchGoogleBusyIntervals(BusinessIntegration $integration, string $date, string $timezone): array
    {
        $token = $this->validGoogleAccessToken($integration);

        if ($token === null) {
            throw new CalendarUnavailableException('Google Calendar sign-in has expired.');
        }

        try {
            $dayStart = CarbonImmutable::parse("{$date} 00:00:00", $timezone);
            $dayEnd = $dayStart->addDay();
            $calendarId = (string) data_get($integration->settings, 'calendar_id', 'primary');

            // Free/busy merges events together, so on days holding our own bookings each event is read separately.
            if ($this->hasSyncedBookingsOn($integration->business_id, $date)) {
                $intervals = $this->busyIntervalsExcludingOwnBookings($integration, $token, $calendarId, $dayStart, $dayEnd);
                $integration->update(['last_checked_at' => now()]);

                return $intervals;
            }

            $response = $this->httpClient()
                ->withToken($token)
                ->post('https://www.googleapis.com/calendar/v3/freeBusy', [
                    'timeMin' => $dayStart->toRfc3339String(),
                    'timeMax' => $dayEnd->toRfc3339String(),
                    'timeZone' => $timezone,
                    'items' => [['id' => $calendarId]],
                ])
                ->throw()
                ->json() ?? [];

            // Calendar IDs contain dots, so they cannot be read with dot notation.
            $calendarResult = $response['calendars'][$calendarId] ?? null;
            $busyList = $calendarResult['busy'] ?? null;

            if (! is_array($busyList) || ! empty($calendarResult['errors'])) {
                throw new CalendarUnavailableException('Google did not return busy times for the selected calendar.');
            }

            $intervals = [];

            foreach ($busyList as $busy) {
                if (! is_array($busy) || empty($busy['start']) || empty($busy['end'])) {
                    continue;
                }

                $mapped = $this->clipEventToDateMinutes(
                    CarbonImmutable::parse((string) $busy['start'])->setTimezone($timezone),
                    CarbonImmutable::parse((string) $busy['end'])->setTimezone($timezone),
                    $dayStart,
                    $dayEnd,
                    'Google Calendar Busy'
                );

                if ($mapped !== null) {
                    $intervals[] = $mapped;
                }
            }

            $integration->update(['last_checked_at' => now()]);

            return $intervals;
        } catch (Throwable $exception) {
            Log::warning('Failed fetching Google Calendar freeBusy', [
                'business_id' => $integration->business_id,
                'error' => $exception->getMessage(),
            ]);

            throw new CalendarUnavailableException('Google Calendar could not be read.', previous: $exception);
        }
    }

    private function hasSyncedBookingsOn(int $businessId, string $date): bool
    {
        return Appointment::query()
            ->where('business_id', $businessId)
            ->whereDate('scheduled_date', $date)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereNotNull('external_event_id')
            ->exists();
    }

    /**
     * Busy intervals from the calendar's event list, leaving out events this app created for its own bookings.
     * Those bookings are already counted against slot capacity, so counting the event too would fill the slot.
     *
     * @return array<int, array{start_minutes: int, end_minutes: int, summary: string}>
     *
     * @throws CalendarUnavailableException
     */
    private function busyIntervalsExcludingOwnBookings(
        BusinessIntegration $integration,
        string $token,
        string $calendarId,
        CarbonImmutable $dayStart,
        CarbonImmutable $dayEnd,
    ): array {
        $events = [];
        $pageToken = null;
        $pages = 0;

        do {
            $response = $this->httpClient()
                ->withToken($token)
                ->get('https://www.googleapis.com/calendar/v3/calendars/'.urlencode($calendarId).'/events', array_filter([
                    'timeMin' => $dayStart->toRfc3339String(),
                    'timeMax' => $dayEnd->toRfc3339String(),
                    'singleEvents' => 'true',
                    'maxResults' => 250,
                    'pageToken' => $pageToken,
                ]))
                ->throw()
                ->json();

            if (! is_array($response['items'] ?? null)) {
                throw new CalendarUnavailableException('Google did not return the events for the selected calendar.');
            }

            array_push($events, ...$response['items']);
            $pageToken = $response['nextPageToken'] ?? null;

            if ($pageToken !== null && ++$pages >= 10) {
                throw new CalendarUnavailableException('The calendar has too many events to read reliably.');
            }
        } while ($pageToken !== null);

        $ownBookings = $this->syncedBookings($integration->business_id, array_column($events, 'id'));
        $intervals = [];

        foreach ($events as $event) {
            $declined = collect($event['attendees'] ?? [])
                ->contains(fn (array $attendee): bool => ($attendee['self'] ?? false) && ($attendee['responseStatus'] ?? '') === 'declined');

            if (($event['status'] ?? '') === 'cancelled'
                || ($event['transparency'] ?? '') === 'transparent'
                || ($event['eventType'] ?? '') === 'workingLocation'
                || $declined) {
                continue;
            }

            $startValue = $event['start']['dateTime'] ?? $event['start']['date'] ?? null;
            $endValue = $event['end']['dateTime'] ?? $event['end']['date'] ?? null;

            if ($startValue === null || $endValue === null) {
                throw new CalendarUnavailableException('The calendar has an event without a readable time.');
            }

            $timezone = $dayStart->getTimezone();
            $start = CarbonImmutable::parse($startValue, $timezone)->setTimezone($timezone);
            $end = CarbonImmutable::parse($endValue, $timezone)->setTimezone($timezone);

            if ($this->isOwnBooking($ownBookings->get($event['id'] ?? ''), $start, $end, $timezone->getName())) {
                continue;
            }

            $interval = $this->clipEventToDateMinutes($start, $end, $dayStart, $dayEnd, 'Google Calendar Busy');

            if ($interval !== null) {
                $intervals[] = $interval;
            }
        }

        return $intervals;
    }

    /**
     * Active appointments that were pushed to a calendar, keyed by their event ID.
     *
     * @param  array<int, string>  $eventIds
     * @return Collection<string, Appointment>
     */
    private function syncedBookings(int $businessId, array $eventIds): Collection
    {
        return Appointment::query()
            ->where('business_id', $businessId)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereIn('external_event_id', $eventIds)
            ->get()
            ->keyBy('external_event_id');
    }

    /**
     * An event counts as our booking only while its time still matches; if someone moved or lengthened it
     * in the calendar, the new time is treated as busy.
     */
    private function isOwnBooking(?Appointment $appointment, CarbonImmutable $start, CarbonImmutable $end, string $timezone): bool
    {
        if (! $appointment instanceof Appointment) {
            return false;
        }

        $bookedStart = CarbonImmutable::parse(
            "{$appointment->scheduled_date?->format('Y-m-d')} {$appointment->scheduled_time}",
            $timezone,
        );
        $bookedEnd = $bookedStart->addMinutes(max(15, (int) ($appointment->duration_minutes ?: 30)));

        return $start->equalTo($bookedStart) && $end->equalTo($bookedEnd);
    }

    /**
     * Fetch and parse VEVENT blocks from a private iCal (.ics) feed URL.
     *
     * @return array<int, array{start_minutes: int, end_minutes: int, summary: string}>
     */
    private function fetchIcalBusyIntervals(BusinessIntegration $integration, string $date, string $timezone): array
    {
        $url = trim((string) data_get($integration->settings, 'ical_url', ''));

        if ($url === '') {
            throw new CalendarUnavailableException('The calendar feed address is missing.');
        }

        try {
            $this->websiteIntegrations->validateWebhookUrl($url);

            $response = $this->httpClient()
                ->timeout(5)
                ->withoutRedirecting()
                ->get($url);

            $body = (string) $response->body();

            if (! $response->successful() || ! str_contains($body, 'BEGIN:VCALENDAR')) {
                throw new CalendarUnavailableException("The calendar feed did not return a calendar (HTTP {$response->status()}).");
            }

            $dayStart = CarbonImmutable::parse("{$date} 00:00:00", $timezone);
            $dayEnd = $dayStart->addDay();
            $events = $this->readIcalEvents($body);
            $movedOccurrences = $this->movedOccurrences($events, $timezone);
            // Google publishes an event created through its API with the UID "{eventId}@google.com".
            $googleEventId = fn (array $event): string => str_replace('@google.com', '', (string) ($event['uid'] ?? ''));
            $ownBookings = $this->syncedBookings($integration->business_id, array_map($googleEventId, $events));
            $intervals = [];

            foreach ($events as $event) {
                $start = $this->parseIcalDateTime((string) ($event['dtstart'] ?? ''), $timezone);
                $end = $this->parseIcalDateTime((string) ($event['dtend'] ?? ''), $timezone);

                if ($start !== null && $end !== null && ($event['cancelled'] ?? false) === false
                    && $this->isOwnBooking($ownBookings->get($googleEventId($event)), $start, $end, $timezone)) {
                    continue;
                }

                foreach ($this->parseIcalEventToIntervals($event, $movedOccurrences, $dayStart, $dayEnd, $timezone) as $interval) {
                    $intervals[] = $interval;
                }
            }

            $integration->update(['last_checked_at' => now()]);

            return $intervals;
        } catch (Throwable $exception) {
            Log::warning('Failed reading external iCal feed', [
                'business_id' => $integration->business_id,
                'error' => $exception->getMessage(),
            ]);

            throw $exception instanceof CalendarUnavailableException
                ? $exception
                : new CalendarUnavailableException('The calendar feed could not be read.', previous: $exception);
        }
    }

    /**
     * Collect the properties of each VEVENT block that affect busy time.
     *
     * @return array<int, array<string, mixed>>
     */
    private function readIcalEvents(string $body): array
    {
        $raw = str_replace(["\r\n ", "\r\n\t", "\n ", "\n\t"], '', $body);
        $events = [];
        $event = null;
        $nestedBlocks = 0;

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);

            if ($line === 'BEGIN:VEVENT') {
                $event = ['exdates' => [], 'rdates' => []];
                $nestedBlocks = 0;

                continue;
            }

            if ($event === null) {
                continue;
            }

            if ($line === 'END:VEVENT') {
                $events[] = $event;
                $event = null;

                continue;
            }

            // Reminders (VALARM) have their own DURATION and SUMMARY, which are not the event's.
            if (str_starts_with($line, 'BEGIN:')) {
                $nestedBlocks++;
            } elseif (str_starts_with($line, 'END:')) {
                $nestedBlocks--;
            }

            if ($nestedBlocks > 0 || ! str_contains($line, ':')) {
                continue;
            }

            [$keyPart, $value] = explode(':', $line, 2);
            $name = strtoupper(explode(';', $keyPart, 2)[0]);

            match ($name) {
                'DTSTART' => $event['dtstart'] = $line,
                'DTEND' => $event['dtend'] = $line,
                'DURATION' => $event['duration'] = trim($value),
                'RRULE' => $event['rrule'] = trim($value),
                'EXDATE' => $event['exdates'][] = $line,
                'RDATE' => $event['rdates'][] = $line,
                'RECURRENCE-ID' => $event['recurrence_id'] = $line,
                'UID' => $event['uid'] = trim($value),
                'SUMMARY' => $event['summary'] = $value,
                'STATUS' => $event['cancelled'] = strtoupper(trim($value)) === 'CANCELLED',
                'TRANSP' => $event['free'] = strtoupper(trim($value)) === 'TRANSPARENT',
                default => null,
            };
        }

        return $events;
    }

    /**
     * Occurrences of a repeating event that were individually edited or cancelled, keyed by event UID.
     *
     * @param  array<int, array<string, mixed>>  $events
     * @return array<string, array<int, int>>
     */
    private function movedOccurrences(array $events, string $timezone): array
    {
        $moved = [];

        foreach ($events as $event) {
            if (! isset($event['uid'], $event['recurrence_id'])) {
                continue;
            }

            $original = $this->parseIcalDateTime($event['recurrence_id'], $timezone);

            if ($original instanceof CarbonImmutable) {
                $moved[$event['uid']][] = $original->getTimestamp();
            }
        }

        return $moved;
    }

    /**
     * Parse a comma-separated EXDATE or RDATE property line.
     *
     * @return array<int, CarbonImmutable>
     */
    private function parseIcalDateList(string $line, string $timezone): array
    {
        [$meta, $values] = explode(':', $line, 2);
        $dates = [];

        foreach (explode(',', $values) as $value) {
            $parsed = $this->parseIcalDateTime("{$meta}:{$value}", $timezone);

            if ($parsed instanceof CarbonImmutable) {
                $dates[] = $parsed;
            }
        }

        return $dates;
    }

    /**
     * Busy intervals one VEVENT contributes to the target day, including repeats.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, array<int, int>>  $movedOccurrences
     * @return array<int, array{start_minutes: int, end_minutes: int, summary: string}>
     *
     * @throws CalendarUnavailableException
     */
    private function parseIcalEventToIntervals(
        array $event,
        array $movedOccurrences,
        CarbonImmutable $dayStart,
        CarbonImmutable $dayEnd,
        string $businessTimezone,
    ): array {
        if (($event['cancelled'] ?? false) === true || ($event['free'] ?? false) === true || empty($event['dtstart'])) {
            return [];
        }

        $start = $this->parseIcalDateTime($event['dtstart'], $businessTimezone);

        if (! $start instanceof CarbonImmutable) {
            throw new CalendarUnavailableException('The calendar feed has an event with an unreadable start time.');
        }

        $isDateOnly = preg_match('/:\d{8}$/', $event['dtstart']) === 1;
        $end = ! empty($event['dtend']) ? $this->parseIcalDateTime($event['dtend'], $businessTimezone) : null;

        if (! $end instanceof CarbonImmutable && preg_match('/^P(?!$)/', (string) ($event['duration'] ?? '')) === 1) {
            $end = $start->add(new \DateInterval($event['duration']));
        }

        if (! $end instanceof CarbonImmutable || $end->lessThanOrEqualTo($start)) {
            $end = $isDateOnly ? $start->addDay() : $start->addMinutes(30);
        }

        $durationSeconds = $end->getTimestamp() - $start->getTimestamp();

        if (isset($event['rrule']) && ! isset($event['recurrence_id'])) {
            $starts = $this->recurrence->occurrencesOverlapping($event['rrule'], $start, $durationSeconds, $dayStart, $dayEnd);
        } else {
            $starts = [$start];
        }

        foreach ($event['rdates'] ?? [] as $line) {
            array_push($starts, ...$this->parseIcalDateList($line, $businessTimezone));
        }

        $skipped = isset($event['recurrence_id']) ? [] : ($movedOccurrences[$event['uid'] ?? ''] ?? []);

        foreach ($event['exdates'] ?? [] as $line) {
            foreach ($this->parseIcalDateList($line, $businessTimezone) as $excluded) {
                $skipped[] = $excluded->getTimestamp();
            }
        }

        $intervals = [];

        foreach ($starts as $occurrence) {
            if (in_array($occurrence->getTimestamp(), $skipped, true)) {
                continue;
            }

            $interval = $this->clipEventToDateMinutes(
                $occurrence->setTimezone($businessTimezone),
                $occurrence->addSeconds($durationSeconds)->setTimezone($businessTimezone),
                $dayStart,
                $dayEnd,
                (string) ($event['summary'] ?? 'External Calendar Busy')
            );

            if ($interval !== null) {
                $intervals[] = $interval;
            }
        }

        return $intervals;
    }

    /**
     * Parse an iCal DTSTART/DTEND property line into a CarbonImmutable timestamp.
     */
    private function parseIcalDateTime(string $line, string $defaultTimezone): ?CarbonImmutable
    {
        if (! str_contains($line, ':')) {
            return null;
        }

        [$meta, $value] = explode(':', $line, 2);
        $value = trim($value);
        $tz = $defaultTimezone;

        if (preg_match('/TZID=([^;:]+)/i', $meta, $matches) === 1) {
            $candidateTz = trim($matches[1]);

            if (in_array($candidateTz, \DateTimeZone::listIdentifiers(), true)) {
                $tz = $candidateTz;
            }
        }

        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $value, $m) === 1) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], 'UTC');
        }

        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $value, $m) === 1) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], $tz);
        }

        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m) === 1) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $tz);
        }

        return null;
    }

    /**
     * Clip a local-timezone event interval against [dayStart, dayEnd] into minute offsets [0..1440].
     *
     * @return array{start_minutes: int, end_minutes: int, summary: string}|null
     */
    private function clipEventToDateMinutes(
        CarbonImmutable $startLocal,
        CarbonImmutable $endLocal,
        CarbonImmutable $dayStart,
        CarbonImmutable $dayEnd,
        string $summary,
    ): ?array {
        if ($endLocal->lessThanOrEqualTo($dayStart) || $startLocal->greaterThanOrEqualTo($dayEnd)) {
            return null;
        }

        $clippedStart = $startLocal->lessThan($dayStart) ? $dayStart : $startLocal;
        $clippedEnd = $endLocal->greaterThan($dayEnd) ? $dayEnd : $endLocal;

        $startMinutes = (int) $dayStart->diffInMinutes($clippedStart);
        $endMinutes = (int) $dayStart->diffInMinutes($clippedEnd);

        if ($endMinutes <= $startMinutes) {
            return null;
        }

        return [
            'start_minutes' => $startMinutes,
            'end_minutes' => $endMinutes,
            'summary' => $summary,
        ];
    }

    /**
     * Retrieve a fresh Google access token, refreshing via refresh_token if expired.
     */
    private function validGoogleAccessToken(BusinessIntegration $integration): ?string
    {
        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $accessToken = trim((string) ($credentials['access_token'] ?? ''));
        $expiresAt = isset($credentials['expires_at']) ? CarbonImmutable::parse((string) $credentials['expires_at']) : null;

        if ($accessToken !== '' && ($expiresAt === null || $expiresAt->isFuture())) {
            return $accessToken;
        }

        $refreshToken = trim((string) ($credentials['refresh_token'] ?? ''));
        $business = $integration->business;

        if ($refreshToken === '' || ! $this->isGoogleOAuthConfigured($business)) {
            return null;
        }

        $oauth = $this->resolveGoogleOAuthConfig($business);

        try {
            $refreshed = $this->httpClient()
                ->asForm()
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $oauth['client_id'],
                    'client_secret' => $oauth['client_secret'],
                    'refresh_token' => $refreshToken,
                    'grant_type' => 'refresh_token',
                ])
                ->throw()
                ->json() ?? [];

            $newAccess = trim((string) ($refreshed['access_token'] ?? ''));

            if ($newAccess === '') {
                return null;
            }

            $credentials['access_token'] = $newAccess;
            $credentials['expires_at'] = now()->addSeconds(max(60, (int) ($refreshed['expires_in'] ?? 3600)) - 30)->toIso8601String();
            $integration->update(['credentials' => $credentials]);

            return $newAccess;
        } catch (Throwable $exception) {
            Log::warning('Failed refreshing Google Calendar access token', [
                'business_id' => $integration->business_id,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function resolveRedirectUri(): string
    {
        $platformRedirect = trim((string) PlatformSetting::getValue(self::SETTING_GOOGLE_REDIRECT_URI, ''));

        if ($platformRedirect !== '') {
            return $platformRedirect;
        }

        $configured = trim((string) config('services.google_calendar.redirect_uri'));

        return $configured !== '' ? $configured : route('integrations.google.callback');
    }

    /**
     * Build HTTP client with Windows CA bundle support.
     */
    private function httpClient(): PendingRequest
    {
        $request = Http::acceptJson()->timeout(10);
        $caBundle = trim((string) config('whatsapp.ca_bundle'));

        if ($caBundle !== '' && is_file($caBundle)) {
            $request = $request->withOptions(['verify' => $caBundle]);
        } elseif (trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === ''
            && is_file(storage_path('certs/cacert.pem'))) {
            $request = $request->withOptions(['verify' => storage_path('certs/cacert.pem')]);
        }

        return $request;
    }
}
