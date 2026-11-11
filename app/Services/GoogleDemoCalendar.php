<?php

namespace App\Services;

use App\Models\PropertyPortalSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleDemoCalendar
{
    private const TOKEN_KEY = 'demo_booking_google_token';

    public function isConfigured(): bool
    {
        return filled(config('demo_booking.google_client_id'))
            && filled(config('demo_booking.google_client_secret'))
            && filled(config('demo_booking.google_redirect_uri'))
            && filled(config('demo_booking.calendar_id'));
    }

    public function isConnected(): bool
    {
        return $this->isConfigured() && $this->token() !== null;
    }

    public function authorizationUrl(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google Calendar credentials are not configured.');
        }

        $state = Str::random(48);
        session(['demo_google_oauth_state' => $state]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('demo_booking.google_client_id'),
            'redirect_uri' => config('demo_booking.google_redirect_uri'),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    public function acceptAuthorization(string $code): void
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('demo_booking.google_client_id'),
            'client_secret' => config('demo_booking.google_client_secret'),
            'redirect_uri' => config('demo_booking.google_redirect_uri'),
            'grant_type' => 'authorization_code',
        ])->throw()->json();

        if (empty($response['refresh_token'])) {
            throw new RuntimeException('Google did not return a refresh token. Revoke the app grant and connect again.');
        }

        PropertyPortalSetting::setGlobalValue(self::TOKEN_KEY, Crypt::encryptString(json_encode([
            'refresh_token' => $response['refresh_token'],
            'access_token' => $response['access_token'] ?? null,
            'expires_at' => now()->addSeconds((int) ($response['expires_in'] ?? 3600))->timestamp,
        ], JSON_THROW_ON_ERROR)));
    }

    /** @return list<array{start: string, end: string}> */
    public function availableSlots(string $date): array
    {
        $tz = config('demo_booking.timezone');
        $day = \Illuminate\Support\Carbon::parse($date, $tz)->startOfDay();
        if ($day->isPast() || $day->gt(now($tz)->addDays((int) config('demo_booking.days_ahead')))
            || ! in_array($day->dayOfWeekIso, config('demo_booking.weekdays'), true)) {
            return [];
        }

        $start = $day->copy()->setHour((int) config('demo_booking.start_hour'))->setMinute(0);
        $end = $day->copy()->setHour((int) config('demo_booking.end_hour'))->setMinute(0);
        $busyResponse = $this->api('POST', 'freeBusy', [
            'timeMin' => $start->toRfc3339String(),
            'timeMax' => $end->toRfc3339String(),
            'timeZone' => $tz,
            'items' => [['id' => config('demo_booking.calendar_id')]],
        ]);
        $busy = $busyResponse->json('calendars', [])[config('demo_booking.calendar_id')]['busy'] ?? [];

        $slots = [];
        $minutes = max(15, (int) config('demo_booking.slot_minutes'));
        for ($cursor = $start->copy(); $cursor->copy()->addMinutes($minutes)->lte($end); $cursor->addMinutes($minutes)) {
            $slotEnd = $cursor->copy()->addMinutes($minutes);
            if ($cursor->lte(now($tz)->addMinutes(15))) {
                continue;
            }
            $conflict = collect($busy)->contains(fn ($interval) =>
                $cursor->lt(\Illuminate\Support\Carbon::parse($interval['end'], $tz))
                && $slotEnd->gt(\Illuminate\Support\Carbon::parse($interval['start'], $tz))
            );
            if (! $conflict) {
                $slots[] = ['start' => $cursor->toIso8601String(), 'end' => $slotEnd->toIso8601String()];
            }
        }

        return $slots;
    }

    /** @return array{event_id: string, meet_url: ?string} */
    public function createMeetEvent(array $booking, \Illuminate\Support\Carbon $start, \Illuminate\Support\Carbon $end): array
    {
        $response = $this->api('POST', 'events', [
            'summary' => 'Property ERP product demo — '.$booking['name'],
            'description' => "Requested workflows:\n".($booking['message'] ?: 'Product walkthrough'),
            'start' => ['dateTime' => $start->toRfc3339String(), 'timeZone' => config('demo_booking.timezone')],
            'end' => ['dateTime' => $end->toRfc3339String(), 'timeZone' => config('demo_booking.timezone')],
            'attendees' => array_values(array_filter([
                ['email' => $booking['email'], 'displayName' => $booking['name']],
                filled(config('demo_booking.notification_email'))
                    && strcasecmp((string) config('demo_booking.notification_email'), (string) $booking['email']) !== 0
                    ? ['email' => config('demo_booking.notification_email')] : null,
            ])),
            'conferenceData' => ['createRequest' => [
                'requestId' => (string) Str::uuid(),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ]],
            'guestsCanModify' => false,
        ], ['conferenceDataVersion' => 1, 'sendUpdates' => 'all']);

        $meetUrl = $response->json('hangoutLink');
        if (! $meetUrl) {
            $videoEntry = collect($response->json('conferenceData.entryPoints', []))->firstWhere('entryPointType', 'video');
            $meetUrl = $videoEntry['uri'] ?? null;
        }

        return [
            'event_id' => $response->json('id'),
            'meet_url' => $meetUrl,
        ];
    }

    private function api(string $method, string $path, array $body = [], array $query = []): \Illuminate\Http\Client\Response
    {
        $token = $this->accessToken();
        $url = $path === 'freeBusy'
            ? 'https://www.googleapis.com/calendar/v3/freeBusy'
            : 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode((string) config('demo_booking.calendar_id')).'/'.$path;
        $request = Http::withToken($token)->acceptJson();
        $response = $request->send($method, $url, ['query' => $query, 'json' => $body])->throw();
        return $response;
    }

    private function accessToken(): string
    {
        $token = $this->token();
        if (! $token) {
            throw new RuntimeException('Google Calendar is not connected.');
        }
        if (($token['expires_at'] ?? 0) > now()->addMinute()->timestamp && filled($token['access_token'] ?? null)) {
            return $token['access_token'];
        }

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('demo_booking.google_client_id'),
            'client_secret' => config('demo_booking.google_client_secret'),
            'refresh_token' => $token['refresh_token'],
            'grant_type' => 'refresh_token',
        ])->throw()->json();

        $token['access_token'] = $response['access_token'];
        $token['expires_at'] = now()->addSeconds((int) ($response['expires_in'] ?? 3600))->timestamp;
        PropertyPortalSetting::setGlobalValue(self::TOKEN_KEY, Crypt::encryptString(json_encode($token, JSON_THROW_ON_ERROR)));

        return $token['access_token'];
    }

    private function token(): ?array
    {
        $value = PropertyPortalSetting::getGlobalValue(self::TOKEN_KEY);
        if (! $value) {
            return null;
        }

        try {
            return json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
    }
}
