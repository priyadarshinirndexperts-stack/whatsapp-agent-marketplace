<?php

namespace App\Domains\Integrations\Http\Controllers;

use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class GoogleCalendarController extends Controller
{
    /**
     * Redirect the workspace owner/admin to Google OAuth consent screen.
     */
    public function redirect(ExternalCalendarService $calendar): RedirectResponse
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business || ! $user?->canManageAgentsFor($business)) {
            abort(403, 'You do not have permission to connect Google Calendar.');
        }

        if (! $calendar->isGoogleOAuthConfigured($business)) {
            return redirect()->route('calendar.index')
                ->with('calendar_error', 'Please enter your Google OAuth Client ID and Client Secret first, or use the private iCal feed URL on the right.');
        }

        $state = Str::random(40);
        session(['google_calendar_oauth_state' => $state, 'google_calendar_oauth_business_id' => $business->getKey()]);

        return redirect()->away($calendar->googleAuthorizationUrl($state, $business));
    }

    /**
     * Handle Google OAuth callback and persist encrypted calendar tokens for the workspace.
     */
    public function callback(Request $request, ExternalCalendarService $calendar): RedirectResponse
    {
        $expectedState = (string) session()->pull('google_calendar_oauth_state', '');
        $businessId = (int) session()->pull('google_calendar_oauth_business_id', 0);
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (! $business instanceof Business
            || $business->getKey() !== $businessId
            || ! $user?->canManageAgentsFor($business)
            || $expectedState === ''
            || ! hash_equals($expectedState, (string) $request->query('state', ''))) {
            abort(403, 'Invalid Google Calendar OAuth state.');
        }

        $code = trim((string) $request->query('code', ''));

        if ($code === '') {
            return redirect()->route('calendar.index')
                ->with('calendar_error', 'Google Calendar authorization was cancelled.');
        }

        try {
            $calendar->completeGoogleOAuth($business, $code);

            return redirect()->route('calendar.index')
                ->with('calendar_status', 'Google Calendar connected! Busy events will automatically block conflicting WhatsApp bookings.');
        } catch (Throwable $exception) {
            Log::error('Google Calendar connection failed', [
                'business_id' => $business->getKey(),
                'exception' => $exception::class,
                'error' => $exception->getMessage(),
            ]);

            return redirect()->route('calendar.index')
                ->with('calendar_error', 'We could not connect Google Calendar. Please try again, and check that you allowed calendar access on the Google screen.');
        }
    }
}
