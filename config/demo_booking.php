<?php

return [
    'google_client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
    'google_client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    'google_redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    'calendar_id' => env('GOOGLE_CALENDAR_ID', 'primary'),
    'timezone' => env('DEMO_BOOKING_TIMEZONE', 'Africa/Nairobi'),
    'notification_email' => env('DEMO_BOOKING_NOTIFICATION_EMAIL'),
    'slot_minutes' => (int) env('DEMO_BOOKING_SLOT_MINUTES', 30),
    'days_ahead' => (int) env('DEMO_BOOKING_DAYS_AHEAD', 30),
    'start_hour' => (int) env('DEMO_BOOKING_START_HOUR', 9),
    'end_hour' => (int) env('DEMO_BOOKING_END_HOUR', 17),
    'weekdays' => [1, 2, 3, 4, 5],
];
