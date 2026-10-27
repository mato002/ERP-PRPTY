# Namecheap cPanel deployment

The `property.updrivehub.com` document root is its `public` subfolder. Keep the Laravel project in the parent folder and point the domain document root at the project's `public` directory. The GitHub Actions workflow uploads the project, including its built `public` files and production PHP dependencies, into the FTP account's home directory. It does not upload `.env` or `storage`.

## Before the first deploy

1. Set the `property@property.updrivehub.com` FTP account's directory to the Laravel project folder (the parent of `public`), not to the `public` folder itself. The domain document root should remain the project's `public` subfolder. This keeps Laravel source files outside the web root while allowing the FTP account to update both application code and public assets.
2. Create the app `.env` on the server. Set production values including `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, MySQL connection details, and `PUBLIC_HTML` to the absolute path of this subdomain's `public` directory. Create a production `storage` directory and ensure Laravel's storage and bootstrap cache directories are writable.
3. Set the `property.updrivehub.com` PHP version to 8.4 in cPanel. The production Composer lockfile includes packages requiring PHP 8.4, and the GitHub build now uses PHP 8.4 too. Ensure required PHP extensions are enabled.
4. Add these GitHub repository Actions secrets:

   | Secret | Value |
   | --- | --- |
   | `FTP_SERVER` | Namecheap FTP hostname (not the cPanel login URL) |
   | `FTP_USERNAME` | FTP account username |
   | `FTP_PASSWORD` | FTP account password |
   Prefer FTPS with a dedicated FTP account scoped to the required directories. The deployment workflow uses explicit FTPS on port 21. Never put credentials or `.env` contents in the repository.

## Deploy and maintain

- Push to `main` or run **Deploy to Namecheap** in GitHub Actions to build production Composer/Node assets and upload them over FTPS. The workflow caches the FTP sync state between runs, so the first run after this change does a full sync and later runs transfer only changed files. Overlapping deploys are serialized so their sync states stay in order.

FTP only transfers files. It cannot run `php artisan migrate`, clear Laravel caches, or install Composer dependencies on the server. When a release needs migrations or cache refreshes, run `php artisan migrate --force` and the required cache commands using a server-side command interface after taking a database backup. Do not expose Artisan through a public PHP upload or web endpoint.
