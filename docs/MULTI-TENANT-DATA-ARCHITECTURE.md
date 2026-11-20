# Multi-tenant data architecture

## Decision

Use one shared application database for Standard Plan agencies. Isolate each agency's data by its property-management workspace owner. Keep the option of moving one agency to a dedicated database later, without making database-per-agency provisioning the default.

## Existing implementation

The application already follows the shared-database model:

- `properties.agent_user_id` is the primary workspace ownership boundary.
- Staff accounts resolve to their agency through `employees.agent_user_id`.
- New workspace records are stamped with the workspace owner through `AgentWorkspaceScope::ownerIdForNewRecord()`.
- `AgentWorkspaceScope` scopes records directly by owner or through their owning property, unit, tenant, message, or other parent record.
- Workspace-aware model scopes and controller queries enforce these boundaries for property agents; super-admin access follows separate rules.

In this application's vocabulary, `pm_tenant_id` identifies a renter/resident. It is not the SaaS agency identifier. Do not add a second `tenant_id` column with an ambiguous meaning; retain `agent_user_id` as the workspace discriminator unless the domain is deliberately renamed across the whole application.

## Identifier policy

Do not retrofit UUID primary keys solely to support agency exports. The current tables use linked numeric IDs throughout the application. A future export/import should preserve primary and foreign key values when moving an isolated agency to an empty dedicated database. If records are merged into a non-empty database, use an explicit old-to-new ID map and update every dependent foreign key transactionally.

## Query indexes

Direct workspace filters should use an owner-first composite index when the query also filters or sorts on additional columns. Child records that inherit ownership through a parent should have indexes on the foreign-key path used by the scoped join. An additive migration now covers the high-traffic property, lease, invoice, and payment paths; continue reviewing indexes against actual query patterns and database `EXPLAIN` output. Do not partition or archive operational/audit tables until measured volume and retention requirements justify the added operational complexity.

## Dedicated-database migration and data handover

Before calling an agency export production-ready, build and maintain an explicit export manifest that:

1. Starts from the agency's workspace owner ID, its properties, and its agency-owned users.
2. Includes all dependent operational, accounting, communication, configuration, and audit rows through verified ownership keys and foreign-key relationships.
3. Excludes platform-wide records and other agencies' rows, including rows without direct ownership columns unless their relationship proves they belong to the agency.
4. Includes the agency's stored uploads and records a relative path plus checksum for each file.
5. Produces a JSON data package and a SQL data export compatible with the target schema version, with a manifest, counts, checksums, and an import/verification procedure.
6. Is checked against cross-agency isolation fixtures before use for a real customer's handover.

The initial declarative table map is in `config/property_workspace_export.php`. It covers the main workspace, asset, lease, invoice, payment, accounting, and selected file records, but it is intentionally marked incomplete until the remaining property tables are registered or explicitly classified. A migration-table registration check is available:

```sh
php artisan property:workspace-export-manifest-check database/migrations/property/<new_migration>.php
```

No complete agency-level JSON/SQL export command exists yet. Existing per-screen report exports are not a substitute for a full workspace handover. Keep the shared database as the current operating model; do not promise one-click dedicated-database migration until the full manifest and import verification are implemented and checked.

## Data ownership and file storage

For new tables containing agency-owned data, add an indexed `agent_user_id` when direct ownership is useful for safe scoping and export. Child rows may inherit ownership from a parent only when that relationship is explicit, consistently enforced, and represented in the export manifest. Store new agency documents under a workspace-specific storage prefix so they can be moved independently. Existing uploads need an inventory and mapping before changing paths.
