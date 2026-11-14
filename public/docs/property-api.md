# Property ERP API v1

The API provides read-only access to property and unit records for approved integrations. Each token belongs to one agency workspace and cannot read another workspace's records.

## Authentication

Create a token in **Property workspace → Settings → API access**. The secret is displayed once. Send it using the `Authorization` header over HTTPS:

```http
Authorization: Bearer pe_live_YOUR_TOKEN
Accept: application/json
```

Revoke a token from the same settings page if it is lost or no longer needed. Tokens may be given a 30-day, 90-day, or one-year expiry.

## Endpoints

| Method | Path | Response |
| --- | --- | --- |
| GET | `/api/v1/properties` | Properties in the token's workspace |
| GET | `/api/v1/properties/{id}/units` | Units for one property in the token's workspace |
| GET | `/api/v1/units` | Units across the token's workspace |

All endpoints accept `per_page` (1–100, default 25) and `page` query parameters. Responses contain `data`, `links`, and `meta` pagination objects. Unknown or out-of-workspace property IDs return `404`.

## Example

```bash
curl -H "Authorization: Bearer pe_live_YOUR_TOKEN" \
     -H "Accept: application/json" \
     "https://your-erp.example/api/v1/properties?per_page=50"
```

## Access and errors

Tokens are restricted to `properties:read` and `units:read`. They do not grant write access or expose tenant contact information, invoices, payment records, or bank details. Missing/invalid/expired credentials return `401`; insufficient ability returns `403`; an unknown workspace property returns `404`; excessive requests are throttled.
