# Property ERP workspace onboarding

## 1. Set up the workspace

Add the company name and contact details in **Settings → Branding**, then configure the collection bank, M-Pesa, staff roles, and communication channels that the agency actually uses. A public customer website domain is optional; the hosting administrator must also point DNS to the application and enable HTTPS for the hostname.

## 2. Import the property register

Open **Properties → Import register** and download the CSV template. The import accepts one row per unit and groups rows by `property_code` (or `property_name` when no code is supplied). Required columns are `property_name` and `unit_label`; rent, unit type, bedrooms, status, address, city, country, and due day are optional. Country values can be entered per property for East African portfolios. Keep a backup of the source file.

The first run defaults to **Preview only**. Review the counts and row warnings. The preview makes no lasting record changes. Correct the CSV and preview again as needed. Uncheck Preview only only after the preview looks right.

## 3. Load tenants and opening balances

Use **Settings → Register imports** for supported legacy registers. Start with tenant and active lease records, then load verified historical receipts, deposits, invoices, and opening balances as appropriate. Run each import in dry-run mode first and review unmatched rows. Historical statement “paid” totals are not automatically treated as verified payments; reconcile actual bank or M-Pesa activity separately.

## 4. Reconcile before going live

Check property and unit totals, tenant-to-unit assignments, lease dates and rent, arrears, deposits, and opening ledger balances against the source system. Import a bank statement or M-Pesa activity sample and confirm the allocations before sending live invoices or reminders.

## 5. Invite users and enable field workflows

Create staff roles and permissions, invite landlord and tenant portal users, and confirm notification templates. Field officers can install the meter-capture PWA, download their route while online, capture readings offline, and sync the queued readings after reconnecting.

## 6. Configure Kenya communications and launch controls

Before sending real tenant messages, select the agency's SMS provider under **Settings → Communications**, enter provider credentials and an approved Sender ID/shortcode, and fund that agency workspace's SMS wallet. A provider account's own balance and the in-app agency wallet are separate controls; configure the agency wallet price in line with the negotiated provider tariff. Advanta and Celcom delivery-report polling requires the provider callback/DLR service and a working scheduler. The in-app proof stores the provider message ID, send result, DLR status, and delivery time; a provider's “sent to network” acknowledgement is not the same as delivery to a handset.

For WhatsApp, add the agency's Meta Cloud API credentials and approved template name/language in communications settings. Template sends are required outside Meta's customer-service window. Meta platform webhook app credentials and verification secret remain platform-managed; configure the webhook URL and subscribe to message status events in Meta. Confirm an agency-specific wallet, Sender ID approval, WhatsApp business number/template approval, and email sender/domain setup with live credentials before rollout.

Set `APP_TIMEZONE=Africa/Nairobi`, configure the scheduler cron and queue worker, and confirm `php artisan schedule:list` includes lease expiry alerts, rent escalations, and SMS delivery reconciliation. See [SCHEDULER-SETUP.md](SCHEDULER-SETUP.md) and [QUEUE-WORKER-SETUP.md](QUEUE-WORKER-SETUP.md).

## Limits to plan for

- The general property-register CSV creates properties and units; it does not create full tenant profiles or leases. Load those through the dedicated supported import workflows.
- Public-domain branding can select a workspace by hostname, but DNS records and TLS certificate provisioning are infrastructure responsibilities. Confirm both before announcing the custom domain.
- Field meter capture is the offline workflow; the whole ERP portal is not an offline-first application.
- The current workflows are Kenya-focused. Do not switch operating currency or tax treatment for another country until local payment and accounting rules have been configured and verified.
