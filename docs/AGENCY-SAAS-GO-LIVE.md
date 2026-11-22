# Agency SaaS go-live controls

This checklist supplements `PRODUCTION-RUNBOOK.md`, `QUEUE-WORKER-SETUP.md`, and `SCHEDULER-SETUP.md`. Passing repository checks does not confirm that a production host has the required services or provider accounts configured.

## Database and access controls

- Apply all pending migrations with a database backup available: `php artisan migrate --force`.
- Confirm the agency staff RBAC, employee workspace-link, payroll tax-profile, payroll statutory snapshot, subscription seat-limit, and operations-health migrations are present in `php artisan migrate:status`.
- Verify each caretaker/field-officer account is linked to an employee and has only assigned properties. The application forces denial of tenant/lease administration, accounting/payroll access, payouts, and exports for field-officer/caretaker accounts.
- Verify plan capacity from a trial tenant: property unit capacity, internal staff seats, and the custom-domain paid add-on. Business (51+ units) is the minimum tier for WhatsApp bulk/conversation use. eTIMS is deliberately available to all active tiers because it supports the agency's tax-invoice compliance.
- Keep tenant identity, lease, landlord agreement, HR, payment proof, requisition, and report-export files on non-public storage. Review legacy paths before exposing a migrated database; existing `public/storage` files cannot be made private by controller changes alone.

## Payroll acceptance

- Have a Kenyan payroll accountant approve the effective-dated PAYE, NSSF, SHIF, Affordable Housing Levy, relief, and deduction calculations before paying staff. Compare payroll examples across the effective-date boundary and for resident/non-resident employees.
- Use current primary references when reviewing the rules: [KRA employer deductions and reliefs guidance](https://www.zd.kra.go.ke/news-center/public-notices/2307-guidance-on-employer-obligations-in-applying-income-tax-deductions%2C-reliefs-and-exemptions), [KRA Affordable Housing Levy notice](https://www.kra.go.ke/news-center/public-notices/2099-collection-of-the-affordable-housing-levy-by-kenya-revenue-authority), and [NSSF Year 4 employer rates](https://www.nssf.or.ke/notice-to-employers-year-4-2026-nssf-contribution-rates).
- Verify employee tax declarations and supporting documents, employer-side statutory expense accounting, remittance liability accounts, payroll journal balancing, and period-lock behavior against the agency's actual Chart of Accounts.
- Reconcile the exported P9-style annual CSV against the official KRA P9 template before filing. The export is a data aid and is not represented as a certified KRA P9 form.
- Confirm payslips and CSV/P9 exports are restricted to authorized agency roles, and verify terminated staff login revocation.

## Billing and subscription recovery

- Confirm plan rows have the expected `included_units` and `included_staff_users`, and verify active subscription ownership is the agency owner account for every linked employee login.
- Configure production Paystack/M-Pesa credentials and complete a sandbox or low-value activation/renewal cycle. Confirm duplicate payment callbacks do not extend a subscription twice.
- Confirm expired agencies can view their data in the renewal grace experience, cannot mutate it, and can renew without losing workspace data.
- Custom domains require both a Professional/Enterprise subscription and platform activation of the paid add-on; verify DNS TXT/CNAME and edge HTTPS issuance before telling an agency its domain is live.

## Queue, scheduler, and provider operations

- Set production `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Africa/Nairobi`, `QUEUE_CONNECTION=database` (or a deliberately configured Redis deployment), shared cache/session stores, and a real mail transport. `config/app.php` reads `APP_TIMEZONE`.
- Install OS cron to run `php artisan schedule:run` every minute. Run a persistent queue worker with the same connection and queues as the app; scheduler cron alone does not send queued messages or process queued reports.
- Keep `failed_jobs` enabled. Confirm `ops_health_alerts` is migrated and super-admin users have valid alert email addresses. Trigger `ops:alert-health` once and verify both the database row and alert delivery.
- Confirm `subscriptions:send-renewal-reminders` and `etims:retry-failed` appear in `php artisan schedule:list`. Verify mail delivery, bounded eTIMS retries, stable provider idempotency keys, and alerting from a staging environment.
- Complete end-to-end provider tests for M-Pesa STK and C2B duplicate callbacks, delayed/out-of-order callbacks, provider timeouts, eTIMS downtime, and worker restart. Review `failed_jobs`, `storage/logs`, and `ops_health_alerts` after each scenario.
- Monitor scheduler heartbeat and worker liveness externally; an in-app queue backlog alert cannot detect a scheduler or worker that is completely stopped unless an external heartbeat is configured.

## Release gate

Do not onboard paying agencies until the payroll accountant has signed the payroll acceptance items, access checks have been verified against real caretaker and accountant roles, provider callback tests pass in staging, and the production host's scheduler, worker, mail, payment, and eTIMS credentials have been confirmed by an operator.
