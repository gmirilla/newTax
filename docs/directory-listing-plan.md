# Plan: Shop Directory (optional listing for online shops)

Status: **plan, not built.** Written 22 December 2026.

## 1. What we are building

A public page on accounttaxng.com where visitors can search for online shops and service providers
that run on AccountTaxNG. Listing is **opt-in per shop**: a company with the Online Storefront turns
it on, chooses what to show, and can remove itself at any time.

Why it is worth doing:
- It gives every shop owner a reason to publish a good storefront (free traffic).
- It gives the marketing site real, searchable, indexable pages (SEO), built from content our customers write.
- It is a selling point for the plans that include the storefront.

Not in scope for the first release: paid or featured listings, reviews and ratings, online payment
for directory visitors, a map, and mobile apps.

## 2. What exists today (and what we reuse)

| Existing | Use in the directory |
|---|---|
| `Storefront` (one per company: `is_enabled`, `description`, `banner_image`, `whatsapp_number`, pickup/delivery fields) | Holds the new listing settings |
| `Tenant` (`name`, `slug`, `logo`, `city`, `state`, `phone`) | Defaults for the listing's name, logo and location |
| `StorefrontProduct`, `StorefrontService`, `StorefrontCategory` (published flags, images) | Item counts, item search, category labels |
| `EnsureStorefrontEnabled` (active tenant + plan allows storefront + shop switched on) | The same test decides whether a listing is visible |
| Public shop URL `/{slug}/shop` | Every listing links here |
| `NoIndexPrivatePages`, `SeoController` sitemap, marketing layout, `db_like()` | Indexing rules, sitemap entries, page chrome, search |
| `config/nigeria_states.php` | State filter |

## 3. Decisions to confirm before building

These change the design. My recommendation is first.

1. **Approval.** Manual approval by a platform admin before a shop appears **(recommended)**, or instant listing with after-the-fact removal.
   A public directory carries our name, so fake shops, prohibited goods and scams are our problem. Manual approval is cheap while volume is low; we can switch to auto-approve for shops that have completed an order later.
2. **Cost.** Included in the storefront plans **(recommended)**, or an add-on fee. Featured listings can become the paid upgrade later.
3. **Location detail.** State + city **(recommended)**. LGA or street-level adds data entry for little gain now.
4. **Categories.** A fixed list of about 25 business categories plus free-text keywords **(recommended)**. Free-text-only categories produce a messy filter.
5. **Address and phone.** The shop chooses whether its pickup address, phone and WhatsApp number appear in the directory. Default: show WhatsApp only. These are private details of a business, so each is its own opt-in.
6. **URL.** `/directory` for the index, `/directory/{state}` and `/directory/category/{slug}` for landing pages.

## 4. Eligibility (a shop appears only when all are true)

Evaluated when the page is built, so a lapsed subscription removes the listing at once with no clean-up job:

- The company is active and its plan includes the storefront (same test as the shop itself).
- The storefront is switched on.
- The company has opted in to the directory **and** the listing is `approved`.
- Listing basics are complete: display name, state, city, category, a description of at least 40 characters, and at least one way to contact (WhatsApp, or pickup address shown).
- At least **3 published products or services** (stops empty shells).

The settings page shows a checklist of what is missing, so the owner knows why they are not live.

## 5. Data model

One migration, re-runnable, no partial indexes, no enums (MariaDB and PostgreSQL both), InnoDB.

**New columns on `storefronts`:**

| Column | Type | Notes |
|---|---|---|
| `directory_opt_in` | boolean, default false | The owner's switch |
| `directory_status` | string(20), default `none` | `none`, `pending`, `approved`, `rejected`, `suspended` (validated in PHP) |
| `directory_name` | string(120) null | Falls back to the company name |
| `directory_tagline` | string(160) null | One line shown on the card |
| `directory_category` | string(40) null | Key from a config list |
| `directory_keywords` | string(255) null | Comma separated, free text |
| `directory_city` | string(80) null | Falls back to the company city |
| `directory_state` | string(40) null | From `nigeria_states`, falls back to the company state |
| `directory_show_phone` | boolean, default false | |
| `directory_show_address` | boolean, default false | Pickup address |
| `directory_submitted_at`, `directory_approved_at` | timestamps null | |
| `directory_reviewed_by` | foreignId null (users, null on delete) | Platform admin |
| `directory_review_note` | text null | Reason shown to the owner on rejection or suspension |

Indexes: `(directory_status, directory_state)` and `(directory_status, directory_category)`.

**New table `directory_reports`:** `id`, `storefront_id` (cascade), `reason` (string 40), `details` (text null), `reporter_ip_hash` (string 64), `status` (`open`/`dismissed`/`actioned`), timestamps. The IP is stored hashed only.

**Config:** `config/directory.php` with the category list, the thresholds (minimum items, description length) and the page size.

## 6. How it works

### Owner side (Settings, Storefront)
- New "Shop Directory" card on Storefront Settings (admin and accountant, same roles as the rest of the storefront settings).
- Fields above, a live eligibility checklist, a preview of the listing card, and a short terms line ("I agree my shop details may be shown publicly. I sell only lawful goods and services").
- Switching on moves the status to `pending` (or `approved` if auto-approve is later enabled). Any later edit to name, tagline, category or description of an **approved** listing sends it back to `pending`, so a shop cannot get approved and then change into something else. Edits to contact toggles do not.
- Switching off removes it immediately.
- Staff, partner-proxy and wrong-plan users cannot change it (403 or redirect).

### Public side
- `/directory`: search box, filters (state, category, products or services), sort (newest, A to Z), paginated cards. Card: logo or banner, name, tagline, city and state, category, item count, "Visit shop".
- Search matches the listing name, tagline, keywords and category label, plus **item names** of published products and services ("bread", "plumbing"). Results that matched on an item show which item.
- `/directory/{state}` and `/directory/category/{slug}`: indexable landing pages with their own title and description.
- Each shop's own page gets a small "Listed in the AccountTaxNG directory" link back, which helps both sides in search.

### Platform admin side (Superadmin)
- "Directory" page: queue of `pending` listings with a preview, **Approve**, **Reject** (reason required), **Suspend** and **Reinstate** actions, each written to the audit log and emailed to the shop owner.
- Open reports list with dismiss or suspend.

### Reporting
"Report this listing" on directory cards and shop pages (reason list plus note), throttled and behind Turnstile when configured. Three open reports from different visitors suspend the listing automatically until a platform admin looks at it (the number is a config value).

## 7. Search implementation

- Start with `db_like()` on the listing columns plus an `EXISTS` subquery over published items. No `FULLTEXT`, no `ILIKE`, no `GROUP_CONCAT`, so it behaves the same on MariaDB 11.4 and PostgreSQL.
- Search terms are trimmed, limited to 60 characters, and `%` and `_` are escaped.
- Fine for the first few thousand listings. If it gets slow, add a small `directory_search_text` column per listing (name, tagline, keywords and item names joined and refreshed by an observer), still plain `LIKE`.

## 8. Security and privacy

- **Whitelisted output only.** The directory never serialises a `Tenant` or `Storefront` model. It builds a plain array per card: name, tagline, location, category, logo URL, shop URL, and the contact fields the owner allowed. Never email, TIN, VAT number, subscription data or tenant id.
- The cross-company queries use `withoutGlobalScope('tenant')` on purpose and are covered by a test that a switched-off, unapproved, suspended or lapsed shop never appears and never leaks a hidden field.
- Public routes are throttled (search 60 a minute per IP). The report form is throttled and Turnstile-protected.
- Free text shown on cards is escaped, and URLs are not auto-linked (the lesson from the asset page injection).
- Images come from the existing upload rules.
- Consent is explicit and logged: terms accepted at, by whom, stored with the opt-in (audit log entry).
- Every status change is audit-logged after the transaction closes.
- Suspending a listing never touches the shop itself; it only hides it from the directory.

## 9. SEO

- Directory pages go in the sitemap (index, state and category landing pages that have at least one listing). Individual shops are already in it.
- `NoIndexPrivatePages` gets `directory.*` added to its indexable list.
- Structured data: `ItemList` on result pages, `LocalBusiness` on landing entries where the owner chose to show an address.
- Landing pages with no listings return 404, never thin pages.
- Search result pages (`?q=`) are `noindex, follow` so the index stays clean.

## 10. Build phases

**Phase 1: working directory (about 3 to 4 days)**
Migration and config; opt-in settings card with checklist and preview; eligibility service; public `/directory` with search, state and category filters and pagination; sitemap and noindex rules; manual-approval queue in Superadmin with approve, reject and suspend; owner emails; tests.

**Phase 2: trust and quality (about 2 days)**
Report listing and auto-suspend; item-level search results; per-state and per-category landing pages; "listed in the directory" backlink on shop pages; audit and abuse tests.

**Phase 3: growth (later, optional)**
Per-listing views and click counts shown to the owner; featured listings as a paid upgrade (billing needed); auto-approve for trusted shops; "near me"; reviews (needs its own moderation plan).

## 11. Tests (per CLAUDE.md)

- **Route tests:** every owner and superadmin route gets a happy path plus a 403 or redirect for a wrong role. Public routes get 200 and 404 cases.
- **Plan gate:** a company on a plan without the storefront cannot opt in (denied) and one with it can (allowed).
- **Eligibility unit tests:** each rule on its own, including the boundary (2 versus 3 items, 39 versus 40 characters).
- **Visibility:** not opted in, pending, rejected, suspended, storefront off, plan lapsed and company inactive are all hidden; approved plus eligible is shown.
- **Leak test:** the rendered directory HTML and JSON contain none of email, TIN, tenant id, or a contact field the owner left off.
- **Search:** name, keyword and item matches; wildcards and very long input are harmless; case-insensitive on both databases (`db_like`).
- **Moderation:** status transitions, edits sending an approved listing back to pending, reasons required, audit rows written, emails sent.
- **Reports:** throttle, Turnstile, auto-suspend threshold, IP stored hashed.
- Rehearse the migration on `mariadb:11.4` before deploying, as the project rules require.

## 12. Risks

| Risk | Handling |
|---|---|
| Scam or illegal shops damage our name | Manual approval, report button, quick suspend, terms accepted at opt-in |
| Edit-after-approval abuse | Material edits return the listing to `pending` |
| Owners expose private contact details by accident | Each contact field is its own opt-in, default off, with a preview |
| Slow search as listings grow | Indexed filters, a denormalised search column if needed |
| Empty directory at launch looks dead | Seed it with our own demo-quality shops only if real ones exist; otherwise hide the nav link until there are at least 10 approved listings (config flag) |
| Moderation workload | Phase 3 auto-approve for shops with completed orders |

## 13. Files expected to change

New: migration, `config/directory.php`, `DirectoryListing` service (eligibility and card building), `DirectoryController` (public), `StorefrontDirectoryController` (owner settings), `Superadmin\DirectoryModerationController`, `DirectoryReport` model, views (`directory/index`, landing, owner settings partial, superadmin queue), mail classes for approved, rejected and suspended, and tests.

Changed: `Storefront` model, Storefront settings view, `NoIndexPrivatePages`, `SeoController`, marketing nav and footer, `routes/web.php`, superadmin nav, `GAPS.md` (remove the item once built).

## Products and services in the directory (Phase 1 of the UX plan, 27 December 2026)

- Shoppers search real products and services. `DirectoryCatalogue::items()` is the single place that decides whether an item may appear.
- Owners control it with "Show my products and services". Shops listed before this change have `directory_items_from = null`, so nothing appears until `php artisan directory:announce-items --send` has emailed them and the notice period (`items_notice_days`) has passed.
- Items matching `watch_terms` in `config/directory.php` are held for a moderator under Superadmin > Shop Directory > Items to check. After changing the list run `php artisan directory:screen-items`.
- Several people reporting one item hides that item only, not the shop.
- Photos get a small WebP copy on upload. Run `php artisan storefront:make-thumbnails` once for older photos.

## Trust and reach (Phase 2 of the UX plan, 27 December 2026)

- **Quick look:** `/directory/{id}` is a normal page (not indexed) that opens as a panel when JavaScript is on (`?panel=1` returns just the panel).
- **"Listed since"** uses `directory_listed_since`, set at the first approval and cleared when the owner leaves the directory. `directory_approved_at` moves with every re-approval, so do not use it for this or for the Newest sort.
- **"20+ orders completed"** is off until the owner ticks it. It counts accepted online orders whose sale is confirmed, one per customer per day, rounded down to `order_steps`.
- **State + category pages:** `/directory/state/{state}/{category}`. Indexed and in the sitemap from `landing_min_listings` shops.
- **Saved shops** live in the visitor's browser (`dir-saved` in localStorage). The server only looks up the ids it is sent.
- **Previews:** `DirectoryService::preview()` renders a shop that may not be public. Only the owner's settings page and Superadmin > Shop Directory > Review in full may call it.

## Growth (Phase 3 of the UX plan, 28 December 2026)

- **Owner stats** (`directory_stats`): one row per listing per day. `DirectoryStats` skips crawlers, superadmins and the owner. Clicks arrive at `POST /directory/hit`; anyone could fake them, so nothing else may depend on them.
- **Ranking:** closest match, then `directory_rank` (0 to 2, `ListingRank`, set nightly by `directory:refresh-ranking`), then a daily rotation inside each group. Item results take one item per shop in turn.
- **Automatic approval** (`DirectoryApproval`, `auto_approve` in the config) applies only to edits. A first listing, a new name and a new category always need a person, which keeps "Listing checked by our team" true. Such edits are listed under Edits to check.
- **Reviews** (`directory_reviews`): one per customer per shop, only from a completed order, through the order's private page. All wait for a moderator. The shop can reply but not hide. `directory:ask-for-reviews` emails each customer once, only for shops that switched reviews on.
- **Sponsored places** (`directory_features`): off until `DIRECTORY_FEATURE_PRICE` is set. References start with `NBF-`; the Paystack webhook must route those to `DirectoryFeatures::settle()` before any subscription code. These payments are deliberately not in `subscription_payments`, which would affect referral rewards and subscription reports.
