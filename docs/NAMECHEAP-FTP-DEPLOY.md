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
   | `DEPLOY_SITE_URL` | `https://property.updrivehub.com` |
   | `DEPLOY_MIGRATION_TOKEN` | A randomly generated secret of at least 32 characters; set the exact same value in the server `.env` |
   Prefer FTPS with a dedicated FTP account scoped to the required directories. The deployment workflow uses explicit FTPS on port 21. Never put credentials or `.env` contents in the repository.

## Deploy and maintain

- Push to `main` or run **Deploy to Namecheap** in GitHub Actions to build production Composer/Node assets and transfer the file delta over FTPS. The workflow compares against the last successful deployment commit and uploads only changed application files, plus rebuilt frontend assets when frontend inputs change. It uploads `vendor/` only when Composer manifests change. Deleted tracked files are removed from the server, excluding runtime data and secrets. Deploys are serialized; a newer deployment cancels an older run so the next delta is calculated from the last successful release.
- To apply migrations without running the full build and application upload, select **Run production migrations** in GitHub Actions and choose **Run workflow**. The runner is included in the normal application deploy; this workflow only sends one authenticated request to the deployed runner and does not upload files. Run a normal application deploy first when the server needs new application or migration files. Add `DEPLOY_MIGRATION_TOKEN=<same secret value>` to the server `.env` and the `DEPLOY_MIGRATION_TOKEN` GitHub Actions secret. Back up the database before running production migrations.
- Deployment excludes development dependencies, source archives, sample exports, local tools, tests, docs, and runtime storage. It includes the Laravel application, migrations, production `vendor/`, and built public assets.

FTP only transfers files. The separate workflow calls a small public PHP runner (uploaded as part of the normal deploy) protected by a bearer token stored in the server `.env` and GitHub Actions secrets; it accepts POST requests only and runs `php artisan migrate --force` inside Laravel. Keep the token private and rotate both copies together if it is exposed.
