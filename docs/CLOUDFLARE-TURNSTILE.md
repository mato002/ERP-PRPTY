# Cloudflare Turnstile for public contact forms

The public contact page (including the Book a demo form) uses Cloudflare Turnstile. The browser widget is only the first step: the application validates every submission with Cloudflare Siteverify before storing an inquiry or creating a demo booking.

## Production setup

1. In Cloudflare, create a Turnstile widget and allow the exact production hostnames used by the public site.
2. Copy its site key and secret key into the production environment:

   ```dotenv
   CLOUDFLARE_TURNSTILE_ENABLED=true
   CLOUDFLARE_TURNSTILE_SITE_KEY=your_public_site_key
   CLOUDFLARE_TURNSTILE_SECRET_KEY=your_private_secret_key
   ```

3. Refresh Laravel's cached configuration after deploying the values (`php artisan config:cache`). Keep the secret key server-side and out of source control.
4. Submit the public contact form and a demo request once to confirm the widget and server-side verification both work.

Production submissions fail closed when Turnstile is missing, invalid, expired, replayed, or unavailable. For local development, the integration is optional unless `CLOUDFLARE_TURNSTILE_ENABLED=true`; Cloudflare provides test keys for development.

Turnstile works whether or not the hostname is proxied through Cloudflare. This integration adds Cloudflare's form challenge and token validation; enabling Cloudflare DNS proxying, WAF rules, or other edge protections remains a Cloudflare zone configuration task.
