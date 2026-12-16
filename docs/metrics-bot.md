# Metrics endpoints for the notification bot

Two read-only URLs. Both need a superadmin's metrics token.

## Setup (once, on the server)

```bash
php artisan migrate
php artisan config:cache && php artisan route:cache   # if you cache these
php artisan metrics:token you@example.com             # shown once; --days=365 by default
```

Running the command again replaces the old token. `--revoke` removes it.
The token stops working if the account loses superadmin or is deactivated.

## Calls

```bash
curl -H "Authorization: Bearer $TOKEN" https://YOUR-DOMAIN/internal/metrics/daily
curl -H "Authorization: Bearer $TOKEN" "https://YOUR-DOMAIN/internal/metrics/alerts?since=2026-12-16T08:00:00Z"
```

| URL | Parameter | Default |
|---|---|---|
| `/internal/metrics/daily` | `date=YYYY-MM-DD` (Lagos day) | yesterday |
| `/internal/metrics/alerts` | `since=<ISO 8601>` (use `Z`, or URL-encode `+`) | 2 hours ago, at most 48 |

Limit: 30 requests a minute. Errors: `401` bad token, `422` bad parameter, `429` too many.

## Daily digest

`signups`, `new_trials`, `trials_expiring` (next 3 days), `conversions` (first ever payment),
`cancellations`, `downgrades` (including trials that ended on Free), `renewals_due` (next 7 days)
and `failed_payments` are each `{ "count": n, "items": [...] }`.
Company items carry `tenant_id`, `company`, `admin_email` and `plan`.

`revenue.day` and `revenue.month_to_date`: `{ "currency", "total", "by_plan": [{ "plan", "amount", "payments" }] }`.

`errors`: `failed_jobs`, `server_errors` (`total`, top 20 `groups`) and `queue_down`.

`trials_expiring`, `renewals_due` and `queue_down` describe **now**, whatever `date` you ask for.

## Alerts

```json
{ "generated_at": "...", "since": "...", "count": 1,
  "alerts": [{ "id": "job_failed:…", "type": "job_failed", "message": "…", "details": {} }] }
```

Types: `payment_failed`, `webhook_failed`, `job_failed`, `queue_down`, `new_error`, `error_spike`
(more than 10 errors in the window; see `config/metrics.php`).

## Bot rules

1. Remember alert `id`s you have sent and skip repeats.
2. Pass the previous response's `generated_at` as the next `since`.
3. **Alert if the call fails or times out.** A dead site or database cannot report itself.

## What it does not cover

- Cancellations, downgrades and trial starts are recorded from the day this is deployed.
- Server errors are exceptions Laravel reports. Errors the code catches and only logs are not counted
  (failed Paystack webhooks are covered separately).
- "Failed payments" means failed subscription renewals reported by Paystack, not abandoned checkouts.
