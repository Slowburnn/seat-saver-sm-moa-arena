# Technical audit of Seat Saver v1

Scope: all 14 files of `seat-saver-sm-moa-arena-main.zip` (≈730 lines) were opened and read. Each finding below was verified in the source; file names refer to the v1 archive. "Fixed in" points to where v2 addresses it.

## Existing functional features (kept)
Staff login with `password_hash`/`password_verify`, session + CSRF token; one concert with editable name/date/time; 15,000 seats in 7 categories with prices; sell / release / check-in; start/end concert; revenue and category table; activity list; a JavaScript event bus with a `ticket:sold` event and three handlers.

## Critical
| # | Finding (verified) | Fixed in v2 |
|---|---|---|
| C1 | **Published default credentials.** `database.sql` seeds `housemanager` with a known hash; `README.md`/`MARIADB.md` print the password `seat-saver-demo`. Anyone who read the repo can sign in. | No default account; `tools/create_admin.php`; migration deactivates the demo account. |
| C2 | **Whole system state in one JSON row** (`seat_saver_state`). `api.php` loads ≈15,000 seat objects, mutates one, and rewrites the whole document on every command, with no locking → concurrent staff overwrite each other (lost sales, double sales). | Relational schema, transactions, row locks, `UNIQUE(event_id, active_seat_id)`; verified with 20 parallel requests. |
| C3 | **No sale records.** Revenue is inferred in `metrics()` by summing the price of every non-`available` seat, so there is no ticket number, buyer, seller or sale time; "reserved" is used to mean *sold*, which makes the `available → reserved → sold` lifecycle impossible to express. | `tickets` table with `ticket_number`, `sold_by`, `sold_at`, `price_at_sale`; separate `reserved` and `sold` states. |

## High
| # | Finding | Fixed in v2 |
|---|---|---|
| H1 | **Broken paths.** README/MARIADB tell users to run `tools/create_staff_user.php`, but there is no `tools/` directory; the script sits in the root and does `require dirname(__DIR__).'/database.php'`, which points *outside* the project and fatals. Same bug in `validate_xampp_config.php`. `database.php` error text refers to a non-existent `XAMPP.md`. | New `tools/` scripts using correct paths; docs rewritten. |
| H2 | **Destructive `reset` action** in `api.php` wipes the entire event and all sales with a single click and no confirmation; any logged-in user can call it. | Removed. Concerts are archived, never wiped; destructive actions confirm via SweetAlert and are role-checked. |
| H3 | **No authorization.** The session stores `seat_saver_role` but no endpoint ever reads it; all users can do everything. | Role-based permissions in `includes/permissions.php`, enforced per endpoint. |
| H4 | **Login/logout are full-page form posts**; no throttling, no account status, no idle/absolute session expiry. | Async Fetch + SweetAlert2, rate limiting, `status`, timeouts. |
| H5 | **Event bus weaknesses** (`assets/app.js`): `emit` loops with `forEach` and no `try/catch`, so one throwing handler stops the rest; no `off`/`once`; the same event name `ticket:sold` is used for the *reserve* action; `ticket:released` / `ticket:checked_in` are emitted by the server log only and have no handlers; handlers are mostly `console.log`. | `EventBus` with isolation, `once/off/observe`; 7 real listeners per ticket event. |
| H6 | **Every response ships all 15,000 seats (~MBs)** and the client re-filters arrays of 15,000 on each render. | Server-side pagination (100 seats/page); stats via SQL. |

## Medium
| # | Finding | Fixed in v2 |
|---|---|---|
| M1 | Check-in and release are allowed whatever the concert status (before it starts, after it ended); only `reserve` checks `ended`. | State machine enforced in `TicketService`. |
| M2 | The seat picker shows only the **first 24** available seats of a category (`slice(0,24)`), so most seats cannot be chosen individually. | Full paged seat grid with search/filter. |
| M3 | DB failures in write commands are reported as HTTP 400 with a vague message (generic `catch (Throwable)`); `InvalidArgumentException` is the only 422 path. | Correct status codes (see API.md). |
| M4 | `validate_xampp_config.php` prints the DB settings **including the password** as JSON. | Replaced by `check_install.php`, which never prints secrets. |
| M5 | `ensurePersistentStateTable()` runs DDL (`CREATE TABLE`) on every request. | Schema only in `database.sql`. |
| M6 | The "virtual show time" (`virtualMinutes`) never advances anywhere in the code, so the clock always shows `T+00m`. | Removed; real timestamps are stored. |
| M7 | UI/text inconsistencies: `login.php` talks about the "Orpheum", "House 01", "theater operations" and "house ledger" in an arena product. | Rewritten for SM MOA Arena. |
| M8 | Only one concert can exist; there is no concert history. | Multiple concerts; archive; reports across concerts. |
| M9 | The sale event records no staff member per ticket (`currentStaffUser() ?? 'staff'` is a constant fallback). | `tickets.sold_by`, `activity_logs.user_id`. |

## Low
- Inline `<style>` block (~3 KB) inside `login.php`; styles duplicated between pages.
- Google Fonts is a hard remote dependency (kept, now with fallback stacks); SweetAlert2 absent in v1.
- `README.md` references "Activity 3" and a `php tools/...` flow that does not exist in the archive.
- `database.sql` header comment refers to `tools/create_staff_user.php` (same path error as H1).
- Page `<title>` and README are the only docs; no tests existed.

## Not found
No SQL injection (all queries were prepared statements), and output escaping in the v1 JS was present (`escapeHtml`). CSRF for the JSON API existed. These were preserved in spirit.
