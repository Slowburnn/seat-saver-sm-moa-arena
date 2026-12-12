# Testing

Raw output of the last full run: [TEST_RESULTS.txt](TEST_RESULTS.txt) (PHP 8.3.6, MariaDB 10.11, Node 22, Ubuntu). **198 checks ran, 198 passed, 0 failed.**

## Run the automated suites
Needs PHP (`pdo_mysql`, `curl`, `mbstring`), a running MariaDB/MySQL and the `mysql` client. The scripts create/drop their own throw-away databases (`seat_saver_test`, `seat_saver_mig`); they never touch `seat_saver`. Use a DB user that may create those databases.
```bash
export SEAT_SAVER_DB_USER=...  SEAT_SAVER_DB_PASSWORD=...   # defaults: root / empty
tests/run_tests.sh        # API + RBAC + DB integrity + concurrency + session expiry
tests/migration_test.sh   # v1 -> v2 migration on a database built from the original v1 schema
# optional (Node 18+):  cd tests/ui && npm install && cd ../.. && tests/run_ui_tests.sh
```

## What was tested and passed
| Suite | Checks | Covers |
|---|---:|---|
| `tests/api_test.php` (live PHP server + DB) | 116 | valid/invalid login, generic error message, no user enumeration, CSRF, cookie flags, session-ID regeneration, login throttling (429 + Retry-After), staff CRUD, password policy, RBAC for every role on sensitive endpoints, inactive account and instant cut-off of a live session, concert lifecycle and invalid transitions, sell / reserve / release / cancel / check-in, duplicate sale and duplicate check-in rejection, unpaid ticket cannot check in, sold ticket cannot be "released", frozen `price_at_sale` after a price change, revenue never double-counted, auto-release at concert end, archive/delete rules, reports (totals, empty ranges, bad filters), DB constraints hit directly with SQL (unique seat/ticket number, FK), logout rules (POST only, CSRF), expired session |
| `tests/concurrency_test.php` | 7 | 20 simultaneous sales (20 separate sessions, 16 server workers) of one seat → exactly 1×201 + 19×409, one DB row; 25 simultaneous sales of different seats → all succeed, revenue exactly 26 × ₱600; 10 simultaneous check-ins → exactly one succeeds, one attendance row |
| `tests/session_test.php` | 6 | idle timeout (2 s server): expiry → 401 `session_expired`, background polling does not extend the session, page redirects to login |
| `tests/migration_test.sh` | 14 | dry run changes nothing; 4 sold + 2 checked-in migrated with v1 prices (₱16,940); seat id mapping; attendance; v1 log copied; demo account deactivated; roles not escalated; old table preserved; second run is a no-op |
| `tests/ui/eventbus.test.mjs` | 11 | multiple listeners, order, payloads, error isolation (sync + async), no duplicate subscriptions, `once`, `off`, self-unsubscribe, thenables |
| `tests/ui/ui_smoke.test.mjs` (real browser JS in **jsdom** against the live server) | 43 | login via `login.js` with SweetAlert feedback; dashboard rendering from DB; seat grid pagination (100 DOM seats); sell flow with confirmation dialog; nothing sold before server confirmation; seven listeners fire; KPIs/revenue/activity/arena map/trace update; 409 conflict dialog and re-sync; start concert; check-in; concerts/staff/reports views; logout confirm, cancel, success; no uncaught JS errors |

Bugs these tests found and that were fixed during development: a deadlock under concurrent sales (gap lock from `SELECT … FOR UPDATE` on a missing row → now insert-first + deadlock retry); `ApiException::$code` clashing with `Exception::$code`; EventBus crashing on thenables without `.catch` (SweetAlert2), which produced a false error dialog; `form.username` named access; a reserved-word column (`row_number`). Found by code review rather than by tests: MariaDB-only `ADD COLUMN IF NOT EXISTS` in `database.sql`, and an `UPDATE` that would have promoted the published demo account to administrator.

## What is NOT verified
- **Real browsers.** jsdom has no layout engine: responsiveness (desktop/tablet/mobile), visual appearance, print layout, SweetAlert animations, and the **Content-Security-Policy** (`script-src 'self'`, set in `includes/security.php`) were *not* exercised in Chrome/Firefox. If a browser reports a CSP violation, loosen the header there.
- **Apache/XAMPP.** Tests used PHP's built-in server. `.htaccess` deny rules and Apache's MIME type for `.js` modules are standard but untested here.
- **MySQL 8.** Only MariaDB 10.11 was used (`LOCK IN SHARE MODE`, generated columns and CHECK constraints are supported by MySQL 8.0.16+, unverified).
- HTTPS cookie `Secure` flag, load/performance at scale, accessibility audit, and polling behaviour across real network drops (only logic-reviewed).

## Manual checklist (≈15 min, in a browser)
1. **Login** – wrong password → red dialog, no reload; show/hide password; right password → welcome dialog → dashboard.
2. **Roles** – sign in as each role: Ticket Staff sees no Reports/Staff and no Start/End/Cancel buttons; calling a forbidden URL in the console returns 403.
3. **Concerts** – create, edit (scheduled only), start, end, archive, delete an empty concert; try editing a live one (refused).
4. **Sell** – Seats → pick *VIP 1* → pick seat → *Sell* → confirm: chip turns navy, KPIs/revenue/activity change, toast, monitor shows `ticket:sold · 7 listeners`.
5. **Two browsers** – sell the same seat from both: second gets *Action not possible*; the first browser's dashboard updates within ~15 s.
6. **Reserve → Release/Sell**, **Cancel & refund** (manager), **Check in** (only when live), duplicate check-in refused.
7. **Reports** – filters, empty range message, *Print* (sidebar and filters hidden, header with filters shown).
8. **Staff** – create, edit, reset password, deactivate (that user is signed out on next click), reactivate.
9. **Logout** – Cancel keeps you in; Confirm signs out; Back button cannot reuse the session.
10. **Responsive** – 1440 px, 820 px, 390 px: sidebar becomes a slide-in menu, tables scroll horizontally, nothing overflows.
11. **Offline** – stop MySQL/Apache: friendly error dialogs, *Offline — retrying* badge, recovery when restarted.
