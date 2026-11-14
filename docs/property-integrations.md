# Property integration adapter contracts

This note documents the integration seams used by property collections and Kenya eTIMS work.

## Bank feeds

- Implement `App\Contracts\Property\BankTransactionProvider` for each bank pull API.
- Return `NormalizedBankTransaction` values; do not create tenant payments in the adapter.
- Register the class in `config/property_integrations.php` under `bank_transaction_providers`.
- `BankTransactionSyncService` sends every normalized item through `PropertyBankTransactionIngestService`, preserving transaction idempotency, tenant matching, suspense, and unmatched-payment review.
- Run a pull with `php artisan property:sync-bank-transactions equity --since=2026-11-01` after credentials and provider endpoints are configured. The command currently rejects providers without a registered pull adapter.
- Webhook adapters should continue to use `PropertyBankTransactionIngestService::ingest()` or the bank webhook routes.

The Equity adapter wraps the existing Equity client. Co-op, KCB, and other providers can add pull adapters when their API specifications and credentials are available. The existing statement upload/reconciliation path remains independent of provider APIs.

## eTIMS

- Implement `App\Contracts\Property\EtimsProvider` using KRA-approved OSCU/VSCU protocol details.
- The provider receives a provider-neutral `EtimsInvoiceDocument` and an `EtimsProviderContext`. The context includes the taxpayer/device identity, an idempotency key, encrypted per-workspace credentials (decrypted only in application memory), environment, and timeout settings.
- Register the provider in `config/etims.php`. Keep `disabled` as the default until approval and testing are complete.
- Configure each workspace in Settings → eTIMS setup. Credentials are stored using Laravel's encrypted model cast. Tax and item classification maps are explicit; the software does not infer KRA tax treatment from a percentage.
- `EtimsSubmissionService::prepareInvoice()` creates an encrypted, durable, idempotent outbox snapshot. `submit()` records retries, provider responses, control/receipt identifiers, and failures.
- `local_sandbox` is a local contract simulator only. Its results use status `simulated`, carry a `LOCAL-` reference, and must never be represented as a KRA fiscal receipt.
- Production submission is blocked unless the connection is marked approved and has an approval timestamp. Only an authorized onboarding workflow should ever set that state.

KRA onboarding, tax mapping, and production approval remain taxpayer-specific. Adapter tests should use mocked HTTP responses and must not send live invoices from automated tests.
