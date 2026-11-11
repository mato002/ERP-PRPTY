# Automatic product demo booking

The public “Book a demo” form supports self-service scheduling through Google Calendar and Google Meet. It reads real busy periods from the selected calendar, offers 30-minute weekday slots (configurable), creates a Calendar event with a Meet conference, and sends Google invitations to the attendee and optional team notification address. The application also sends a confirmation email and logs the booking.

Until the calendar is connected, the form stays in inquiry mode and does not claim a time has been booked.

## One-time Google setup

1. Create or select a Google Cloud project and enable the Google Calendar API.
2. Configure the OAuth consent screen for the Google account that owns the demo calendar. Add these scopes: `https://www.googleapis.com/auth/calendar.freebusy` and `https://www.googleapis.com/auth/calendar.events`.
3. Create an OAuth client ID of type **Web application**. Add the production URL as an authorized redirect URI, exactly:
   `https://YOUR_PUBLIC_HOST/google-calendar/demo-booking/callback`
4. Set these values in the production `.env`:
   - `GOOGLE_CALENDAR_CLIENT_ID`
   - `GOOGLE_CALENDAR_CLIENT_SECRET`
   - `GOOGLE_CALENDAR_REDIRECT_URI`
   - `GOOGLE_CALENDAR_ID` (usually `primary`)
   - `DEMO_BOOKING_NOTIFICATION_EMAIL` (team inbox; also invited to the event)
   - `DEMO_BOOKING_TIMEZONE=Africa/Nairobi`
5. Set production mail delivery (`MAIL_MAILER`, SMTP host/port/user/password, and a verified `MAIL_FROM_ADDRESS`) so the application confirmation email can be delivered. Google Calendar separately sends the event invitation and manages its reminder policy.
6. Run the normal production migration deploy so `demo_bookings` is created.
7. Sign in as a super admin, open **Super Admin → Communications**, and click **Connect Google Calendar**. Authorize the calendar account. The OAuth refresh token is stored encrypted in `property_portal_settings` using `APP_KEY`.

The default booking window is weekdays 09:00–17:00 for the next 30 days. Adjust `DEMO_BOOKING_SLOT_MINUTES`, `DEMO_BOOKING_START_HOUR`, `DEMO_BOOKING_END_HOUR`, and `DEMO_BOOKING_DAYS_AHEAD` as needed. After changing `.env`, refresh Laravel's production configuration cache.

Bookings are confirmed only after Google accepts the event creation. The guest and configured team email are Calendar attendees; the app also sends the guest a plain-text confirmation and writes a booking record for audit/reporting.
