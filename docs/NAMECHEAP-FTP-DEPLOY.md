# Namecheap cPanel deployment

This project uses Laravel with the app in a directory beside `public_html`. The GitHub Actions workflow uploads the app and its built PHP dependencies to the app directory, and uploads Vite's `public/build` assets to the existing web root. It does not upload `.env` or `storage`.

## Before the first deploy

1. Keep the Laravel app outside the public web root (for example, `/home/CPANEL_USER/property`) and configure the existing public web root to bootstrap that app. The FTP workflow does not replace or rewrite the web root's `index.php`.
2. Create the app `.env` on the server. Set production values including `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, MySQL connection details, and `PUBLIC_HTML` to the absolute `public_html` path. Create a production `storage` directory and ensure Laravel's storage and bootstrap cache directories are writable.
3. Build the app's `vendor` dependencies with Composer before uploading, or upload the production `vendor` directory from the GitHub build. Verify the cPanel PHP version is 8.3 or newer and required PHP extensions are enabled.
4. Add these GitHub repository Actions secrets:

   | Secret | Value |
   | --- | --- |
   | `FTP_SERVER` | Namecheap FTP hostname (not the cPanel login URL) |
   | `FTP_USERNAME` | FTP account username |
   | `FTP_PASSWORD` | FTP account password |
   | `FTP_APP_DIR` | Absolute FTP path to the Laravel app directory, ending in `/` |
   | `FTP_PUBLIC_BUILD_DIR` | Absolute FTP path to `public_html/build/`, ending in `/` |
   Prefer FTPS with a dedicated FTP account scoped to the required directories. The deployment workflow uses explicit FTPS on port 21. Never put credentials or `.env` contents in the repository.

## Deploy and maintain

- Push to `main` or run **Deploy to Namecheap** in GitHub Actions to build production Composer/Node assets and upload them over FTPS.

FTP only transfers files. It cannot run `php artisan migrate`, clear Laravel caches, or install Composer dependencies on the server. When a release needs migrations or cache refreshes, run `php artisan migrate --force` and the required cache commands using a server-side command interface after taking a database backup. Do not expose Artisan through a public PHP upload or web endpoint.
