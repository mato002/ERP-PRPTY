<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\GoogleDemoCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SuperAdminDemoBookingController
{
    public function connect(GoogleDemoCalendar $calendar): RedirectResponse
    {
        abort_unless($calendar->isConfigured(), 503, 'Add Google Calendar OAuth credentials and redirect URI to .env first.');

        return redirect()->away($calendar->authorizationUrl());
    }

    public function callback(Request $request, GoogleDemoCalendar $calendar): RedirectResponse
    {
        abort_unless(hash_equals((string) session('demo_google_oauth_state'), (string) $request->query('state')), 419, 'Google authorization state did not match.');
        session()->forget('demo_google_oauth_state');
        abort_if($request->filled('error'), 400, 'Google Calendar authorization was declined.');
        abort_unless($request->filled('code'), 400, 'Google did not return an authorization code.');

        $calendar->acceptAuthorization((string) $request->query('code'));

        return redirect()->route('superadmin.dashboard')->with('success', 'Google Calendar is connected for demo booking.');
    }
}
