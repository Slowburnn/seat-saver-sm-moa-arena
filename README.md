# Seat Saver — SM MOA Arena Concert Operations

A database-driven, event-driven concert operations system for **SM MOA Arena** (15,000 seats, 7 ticket categories), built with PHP 8, MariaDB/MySQL, vanilla JavaScript (ES modules), the Fetch API and SweetAlert2. Made for an *Event-Driven Programming* course.

**Workflow:** Staff sign-in → manage concert schedule → select seats → sell tickets → revenue updates → check in tickets → start/end concert → review reports.

| Category | Price | Capacity |
|---|---:|---:|
| VIP 1 | ₱4,100 | 1,000 |
| VIP 2 | ₱3,590 | 1,000 |
| VIP 3 | ₱3,590 | 1,000 |
| Lower Box A | ₱2,690 | 2,500 |
| Lower Box B | ₱1,990 | 2,500 |
| Upper Box | ₱1,350 | 3,000 |
| General Admission | ₱600 | 4,000 |
| **Total** | | **15,000** |

## Requirements
- XAMPP (Apache + PHP **8.1+** + MariaDB 10.4+) — or any PHP 8.1+ with `pdo_mysql`, `mbstring`, and MySQL 8.0.16+/MariaDB 10.4+.
- No Composer, no npm, no build step for the application. SweetAlert2 is vendored in `assets/vendor/` (works offline). Only the Google Fonts stylesheet is loaded remotely, with system-font fallbacks.

## Install (XAMPP, Windows/macOS/Linux)
1. Copy this folder to `htdocs/seat-saver` (so the app is at `http://localhost/seat-saver/`).
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Create the database: open phpMyAdmin → *Import* → choose `database.sql` → *Go*. (Or: `mysql -u root < database.sql`.) This creates `seat_saver`, all tables, the 7 categories and all 15,000 seats.
4. Copy `config/config.local.php.example` to `config/config.local.php` and set the DB user/password (XAMPP default: user `root`, empty password).
5. Create the first administrator (CLI only — there is **no** public registration):
   ```bash
   php tools/create_admin.php --username=admin --full-name="Your Name" --with-sample-event
   ```
   You are prompted for a password (min. 12 characters). XAMPP's PHP is at `C:\xampp\php\php.exe`.
6. Verify: `php tools/check_install.php`, then open `http://localhost/seat-saver/` and sign in.

Quick local run without Apache: `php -S localhost:8000` in this folder, then open `http://localhost:8000`.

**Upgrading from Seat Saver v1?** See [MARIADB.md](MARIADB.md#upgrading-from-v1): import the new `database.sql`, run `php tools/migrate_v1.php`, then create your admin.

## Roles and permissions (enforced in PHP, not in JavaScript)
| Capability | Administrator | Event Manager | Ticket Staff |
|---|:--:|:--:|:--:|
| View concerts, seats, tickets, dashboard, activity | ✔ | ✔ | ✔ |
| Sell, reserve, release reservations, validate, check in | ✔ | ✔ | ✔ |
| Cancel/refund a sold ticket | ✔ | ✔ | — |
| Create / edit / archive / delete concerts, start / end concert | ✔ | ✔ | — |
| Reports | ✔ | ✔ | — |
| Edit ticket-category prices | ✔ | — | — |
| Manage staff accounts (create, edit, deactivate, reset password) | ✔ | — | — |

The single source of truth is `includes/permissions.php`; every endpoint declares the permission it needs. Hiding a button is only cosmetic. A deactivated account or changed role takes effect on its very next request. There is no per-concert staff assignment: Ticket Staff see all non-archived concerts.

## Main features
- **Async login/logout** (Fetch + SweetAlert2), CSRF tokens, session-ID regeneration, HttpOnly/SameSite cookies, 30-min idle and 8-h absolute session expiry, login throttling (5 failures/user or 20/IP per 15 min → HTTP 429).
- **Relational database** (InnoDB, FKs, unique keys, transactions, row locks). Double-selling is impossible at the database level.
- **Ticket lifecycle** `available → reserved → sold → checked_in`; releasing a reservation frees the seat; a sold ticket can only leave via a manager's *Cancel & refund*; check-in only when the concert is **live**; nothing changes after a concert ends.
- **Concert lifecycle** `scheduled → live → ended`, then *archive*. Concerts with sales cannot be deleted; history is never destroyed.
- **Price history**: `tickets.price_at_sale` freezes the price; changing a category price only affects future sales.
- **Dashboard** with six KPIs, seat availability per category, revenue per category, 7-day sales trend, attendance donut, activity log and a live **event-bus monitor**.
- **Seat map** loading 100 seats per page (never the whole arena).
- **Reports**: sales & revenue (by category/day/ticket), attendance (no-shows, scans per hour), concert summary, staff activity; date/concert/category filters; print-friendly.
- **Refresh model**: your own actions update the screen immediately (after the server confirms); other users' changes arrive by **polling** every 15 s (not push — see the [event-driven document](docs/EVENT_DRIVEN_DOCUMENTATION.md#what-is-immediate-polled-or-pushed)).

## Project structure
```
api/            JSON endpoints: auth/ events/ tickets/ dashboard/ staff/ categories/ reports/
assets/css      app.css (login + dashboard, print styles)
assets/js       app.js (entry), login.js, listeners.js (ALL event listeners), core/ (eventbus, api, actions, ui, state, icons), views/
assets/vendor   SweetAlert2 (MIT)
config/         app.php (settings), database.php (PDO), config.local.php.example
includes/       bootstrap, helpers (api_endpoint wrapper, validation), security (CSRF/session), auth, permissions
services/       Auth/Staff/Event/Ticket/Dashboard/Report/Category/Activity services (business rules + SQL)
tools/          create_admin.php, migrate_v1.php, check_install.php, generate_erd.php
tests/          PHP integration tests, migration test, optional jsdom UI tests
docs/           AUDIT.md, API.md, ERD.md, EVENT_DRIVEN_DOCUMENTATION.md, TESTING.md, TEST_RESULTS.txt
database.sql  dashboard.php  login.php  index.php
```
Non-web directories contain `.htaccess` files that deny direct access on Apache; `config/config.local.php` is git-ignored.

## Documentation
[Technical audit of v1](docs/AUDIT.md) · [API reference](docs/API.md) · [ERD](docs/ERD.md) · [Event-driven programming explained](docs/EVENT_DRIVEN_DOCUMENTATION.md) · [Testing & results](docs/TESTING.md) · [Database setup](MARIADB.md)

## Troubleshooting
| Symptom | Fix |
|---|---|
| Login page says *database is not reachable* | Start MySQL in XAMPP; check `config/config.local.php`; run `php tools/check_install.php`. |
| `Unknown database 'seat_saver'` | Import `database.sql` (step 3). |
| `Access denied for user` | Fix `user`/`password` in `config/config.local.php`, or use env vars `SEAT_SAVER_DB_*`. |
| Cannot sign in, no account | Run `php tools/create_admin.php` (no default account exists by design). |
| *Too many failed sign-in attempts* | Wait 15 minutes, or `DELETE FROM login_attempts;` as DBA. |
| Page works but nothing updates / blank dashboard | Open the browser console; confirm `assets/js/*.js` are served as JavaScript (ES modules need `Content-Type: text/javascript`; Apache/XAMPP does this by default). |
| 500 errors | Check the Apache/PHP error log. Set `'app' => ['debug' => true]` in `config.local.php` temporarily to see the message in the JSON response (development only). |
| `CREATE PROCEDURE` error on import | Use phpMyAdmin or the `mysql` client (they understand the `DELIMITER` lines in `database.sql`). |

## Known limitations
- Reservations do not expire on a timer; staff release them manually, or they are auto-released when the concert ends.
- Seats are numbered 50 per row (R01–S01 …) — the original reference plan has no row geometry, so rows are a logical grouping.
- Updates from other users arrive within one polling interval (default 15 s), not instantly.
- "Remember me" was deliberately **not** implemented: a long-lived login cookie on a ticket-office system is a security risk.
- Visual/responsive layout and the Content-Security-Policy have not been verified in a real browser by the author (see [TESTING.md](docs/TESTING.md#what-is-not-verified)).
