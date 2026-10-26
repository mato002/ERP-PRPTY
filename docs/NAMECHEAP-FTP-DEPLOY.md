# Namecheap cPanel deployment

This project uses Laravel with the app in a directory beside `public_html`. The GitHub Actions workflows upload the app and its built PHP dependencies to the app directory, and upload Vite's `public/build` assets to the existing web root. They do not upload `.env` or `storage`.

## Before the first deploy

1. In cPanel, enable SSH access and create an SSH key for GitHub Actions. FTP alone cannot run Composer or Laravel Artisan commands.
2. Keep the Laravel app outside the public web root (for example, `/home/CPANEL_USER/property`) and configure the existing public web root to bootstrap that app. The FTP workflows do not replace or rewrite the web root's `index.php`.
3. Create the app `.env` on the server. Set production values including `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, MySQL connection details, and `PUBLIC_HTML` to the absolute `public_html` path. Create a production `storage` directory and ensure Laravel's storage and bootstrap cache directories are writable.
4. Verify the cPanel PHP CLI version is 8.3 or newer and that required PHP extensions are enabled.
5. Add these GitHub repository Actions secrets:

   | Secret | Value |
   | --- | --- |
   | `FTP_SERVER` | Namecheap FTP hostname (not the cPanel login URL) |
   | `FTP_USERNAME` | FTP account username |
   | `FTP_PASSWORD` | FTP account password |
   | `FTP_APP_DIR` | Absolute FTP path to the Laravel app directory, ending in `/` |
   | `FTP_PUBLIC_BUILD_DIR` | Absolute FTP path to `public_html/build/`, ending in `/` |
   | `SSH_HOST` | Namecheap SSH hostname |
   | `SSH_USERNAME` | cPanel SSH username |
   | `SSH_PRIVATE_KEY` | Private key matching the authorized cPanel SSH key |
   | `SSH_PORT` | SSH port, usually `22` |
   | `SSH_APP_PATH` | Absolute server filesystem path to the Laravel app |

   Prefer FTPS with a dedicated FTP account scoped to the required directories. The deployment workflow uses explicit FTPS on port 21. Never put credentials or `.env` contents in the repository.

## Deploy and maintain

- Push to `main` or run **Deploy to Namecheap** in GitHub Actions to build production Composer/Node assets and upload them over FTPS.
- After deploying code that adds or changes migrations, run **Run database migrations** manually in GitHub Actions. It runs `php artisan migrate --force` in the app directory.
- Run **Refresh Laravel caches** after changing production environment settings or when cache refresh is needed. It clears optimized caches and rebuilds config and view caches.

The migration workflow changes the production database. Review the pending migration files and take a database backup before running it. The deployment workflow does not run migrations automatically.

If cPanel SSH is unavailable, these migration and cache workflows cannot work over FTP. Use cPanel Terminal to run the equivalent commands from the app directory.
