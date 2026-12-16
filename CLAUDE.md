# NaijaBooks — Claude Code Project Guide

## Stack
- Laravel 13, PHP 8.3
- **Database: MariaDB 11.4 in production, PostgreSQL for local dev and tests**
- Blade + Alpine.js + Tailwind CSS frontend
- Paystack for payments (Nigerian market)

---

## Database Rules — CRITICAL

**Production is MariaDB 11.4. Local development and the test suite run PostgreSQL.** All SQL and every migration must work on **both**. Passing tests on PostgreSQL does not show that something works in production.

### Prefer Eloquent and the query builder
They translate for each database. Only drop to `selectRaw` / `whereRaw` / `DB::statement` when there is no builder equivalent.

### Case-insensitive search
Never hard-code `ilike`; MariaDB does not have it. Use the `db_like()` helper (`app/helpers.php`):
```php
->where('name', db_like(), '%' . $search . '%')
```

### Raw SQL: use only what both understand
| Works on only one | Use instead |
|---|---|
| `ILIKE` | `db_like()` |
| `IFNULL(a, b)` | `COALESCE(a, b)` |
| `CURDATE()` | `CURRENT_DATE` |
| `RAND()` / `RANDOM()` | `inRandomOrder()` |
| `a::date`, `a::text` | `CAST(a AS date)`, or `whereDate()` |
| `\|\|` to join strings | `CONCAT(a, b)` |
| `GROUP_CONCAT` / `string_agg` | group in PHP |
| `FILTER (WHERE ...)` | `SUM(CASE WHEN ... THEN 1 ELSE 0 END)` |

Date formatting and date arithmetic have no shared form (`TO_CHAR` / `DATE_FORMAT`). Group in PHP, or branch on `DB::getDriverName()` as `InventoryReportController` does.

### Migrations
- MariaDB **cannot roll back schema changes**. A failed migration leaves its earlier statements applied, so make it safe to run again.
- Tables must be **InnoDB** (the default in `config/database.php`). MyISAM silently ignores transactions and foreign keys.
- No partial indexes (`CREATE INDEX ... WHERE`) on MariaDB. Branch by driver; see the `tenant_payment_gateways` migration.
- Changing an `enum` or check constraint needs a separate statement for each driver.
- Test a migration that uses raw SQL, or changes existing tables, against a real MariaDB 11.4 (for example the `mariadb:11.4` Docker image) before deploying. MySQL is not a substitute: some existing migrations use MariaDB-only syntax.

---

## Code Conventions

### Tenant scoping
- Most models have a `tenant` global scope; bypass with `->withoutGlobalScope('tenant')` when querying across tenant boundaries in controllers that already resolve the tenant from `auth()->user()->tenant`.
- Always filter `->where('tenant_id', $tenant->id)` explicitly after bypassing the scope.

### Intelephense P1013 errors on `auth()`
`auth()->user()` and `auth()->id()` show Intelephense "Undefined method" warnings throughout the codebase. These are **pre-existing IDE false positives** — not real runtime errors. Ignore them.

### Policy tenant comparisons
All policy `tenant_id` comparisons use `==` (loose equality), not `===`. This is intentional: `User.tenant_id` is cast to `int` but related model `tenant_id` columns are not, so strict comparison fails.

### Audit logging
`AuditLog::record()` calls are placed **after** `DB::transaction()` closes, never inside. This prevents business transaction rollbacks from wiping audit records.

### GL account codes
| Code | Account |
|---|---|
| 1100 | Accounts Receivable |
| 1200 | General Inventory |
| 1201 | Raw Materials Inventory |
| 1202 | Finished Goods Inventory |
| 2001 | Accounts Payable |
| 3001 | Owner's Equity |
| 4001 | Revenue |

---

## Testing Requirements

Every new feature or route added to the codebase **must** have corresponding tests.

### Test structure
- **Unit tests** (`tests/Unit/`) — test model methods in isolation via `new Model([...])`. No database, no HTTP, no `RefreshDatabase`. These run fast.
- **Feature tests** (`tests/Feature/`) — test service layer and HTTP lifecycle end-to-end with `RefreshDatabase`.

### HTTP feature test setup
Routes under `middleware('plan:feature_name')` require:
1. A `Plan` with `limits = ['feature_name' => true]`
2. The `Tenant` with `plan_id`, `subscription_status = 'active'`, and `subscription_expires_at` in the future
3. `app(BookkeepingService::class)->provisionDefaultAccounts($tenant)` for any test that posts GL entries

```php
// Minimum setup for inventory routes:
$plan = Plan::create(['slug' => 'business', ..., 'limits' => ['inventory' => true]]);
$tenant = Tenant::create([..., 'plan_id' => $plan->id, 'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear()]);
```

### Bypassing global scopes in tests
When seeding test data directly (not via HTTP), bypass tenant global scopes:
```php
InventoryItem::withoutGlobalScope('tenant')->create([...]);
RestockRequest::withoutGlobalScope('tenant')->create([...]);
```

### What to test per feature
| What changed | Required tests |
|---|---|
| New route | HTTP test: happy path + 403/redirect for unauthorised role |
| New model method | Unit test covering normal case + edge/boundary case |
| GL-posting action | Assert `Transaction` and `JournalEntry` debits == credits |
| Plan/limit gate | Test allowed plan and denied plan separately |

---

## Module Access Pattern

Routes are protected with `middleware('plan:feature_name')` which checks both plan-level (`Tenant::planAllows()`) and user-level (`User::canAccess()`) access.

Nav availability variables (`$canInventory`, `$canManufacturing`, `$canMaintenance`, etc.) are computed once in `resources/views/layouts/app.blade.php`.

Current plan feature flags: `payroll`, `firs`, `advanced_reports`, `inventory`, `inventory_reports`, `manufacturing`, `maintenance`, `api_access`.
