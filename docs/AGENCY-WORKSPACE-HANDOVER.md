# Agency workspace handover

The `agency:export` and `agency:import` commands use `config/property_workspace_export.php` as the ownership contract. Export refuses to run until `complete` is true and every property table created by migrations is either in `tables` or explicitly classified as `platform_global` / `excluded`. The existing map is intentionally incomplete, so complete its ownership decisions before production use.

```powershell
php artisan agency:export 123
php artisan agency:import storage/app/exports/agency_123_YYYYMMDD_HHMMSS
```

Export creates `manifest.json`, `data.json`, `dump.sql`, and copied referenced files under `storage/app/exports/`. `pm_leases` are resolved from the exported `pm_tenants` IDs, then association tables and dependent records are resolved in manifest order. IDs are retained.

Import is MySQL-only. Run migrations on a dedicated target database first; its latest migration name and batch must match the package. The importer refuses any non-empty table other than `migrations`, verifies package SHA-256 hashes before writing, inserts rows in manifest order inside a transaction, checks foreign-key relationships explicitly (MySQL does not recheck them when `FOREIGN_KEY_CHECKS` is turned back on), copies files without overwriting existing target files, and verifies table row counts. Session FK checks are restored to their prior value in `finally` handling.

Keep the package as sensitive as a database backup: it includes workspace user records and uploaded documents. The generated SQL dump is a handover artifact; `agency:import` uses the structured JSON snapshot so it can verify rows and transactional failures.
