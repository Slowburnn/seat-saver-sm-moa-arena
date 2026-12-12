# API reference

All endpoints live under `api/`, accept/return JSON, and are wrapped by `api_endpoint()` (`includes/helpers.php`), which performs in this order: HTTP method check → session + idle-timeout + live account check → permission check (RBAC) → CSRF check (POST) → JSON parsing → handler → error mapping.

**POST requests need** `Content-Type: application/json` and the header `X-CSRF-Token: <token>` (the token is in `<meta name="csrf-token">` and in the login response).
Background polling sends `X-Background-Poll: 1`, which stops the request from extending the idle timer.

## Response format
```json
{ "success": true,  "message": "Ticket TKT-0001-AB12CD34 sold for VIP1-R01-S01.", "data": { }, "event": "ticket:sold" }
{ "success": false, "message": "This seat is no longer available.", "errors": { }, "code": "seat_taken" }
```
`event` is the frontend event name the browser must dispatch (only present on successful writes). `errors` holds per-field messages for 422 and `retry_after` for 429.

| HTTP | Used for |
|---|---|
| 200 / 201 | success / created |
| 400 | body is not valid JSON |
| 401 | not signed in or session ended (`code`: `unauthenticated`, `session_expired`, `invalid_credentials`) |
| 403 | role lacks permission, or CSRF token invalid (`code: csrf`) |
| 404 | concert / seat / ticket / account not found |
| 405 | wrong HTTP method (e.g. GET on logout) |
| 409 | state conflict: seat taken, invalid lifecycle transition, duplicate username |
| 422 | validation failed (`errors` per field) |
| 429 | login throttled (`Retry-After` header) |
| 500 | unexpected error (details only in the server log) |

## Endpoints
`Perm` = permission name from `includes/permissions.php`. *Emits* = value of the response `event` field.

### Auth
| Method & path | Perm | Body / query | Emits |
|---|---|---|---|
| POST `auth/login.php` | public | `username`, `password` | `auth:login` (data: `user`, `csrf_token`, `redirect`) |
| POST `auth/logout.php` | signed in | – | `auth:logout` |
| GET `auth/session.php` | signed in | – (returns `user`, `permissions`, `csrf_token`) | – |

### Concerts (`events`)
| Method & path | Perm | Body / query | Emits |
|---|---|---|---|
| GET `events/list.php` | event.view | `archived` (`0`/`1`/`all`), `status`, `q`, `from`, `to` → also `default_event_id` | – |
| POST `events/create.php` | event.manage | `event_name`, `venue?`, `event_date`, `start_time` | `event:created` |
| POST `events/update.php` | event.manage | `id` + same fields (only while `scheduled`) | `event:updated` |
| POST `events/start.php` | event.lifecycle | `id` (`scheduled → live`) | `event:started` |
| POST `events/end.php` | event.lifecycle | `id` (`live → ended`; unpaid reservations auto-released) | `event:ended` |
| POST `events/archive.php` | event.manage | `id` (ended only) | `event:archived` |
| POST `events/delete.php` | event.manage | `id` (scheduled **and** never had tickets) | `event:deleted` |

### Tickets
All write endpoints need `event_id`. Responses contain `ticket`, `activity` (the persisted log row) and `stats` (fresh dashboard numbers computed after commit).

| Method & path | Perm | Body / query | Emits |
|---|---|---|---|
| GET `tickets/seats.php` | ticket.view | `event_id`, `category?`, `status?` (`available`/`reserved`/`sold`/`checked_in`), `q?`, `page?`, `per_page?` (≤200) | – |
| GET `tickets/list.php` | ticket.view | `event_id`, `status?`, `category?`, `q?`, `page?`, `per_page?` (≤100) | – |
| GET `tickets/validate.php` | ticket.validate | `event_id`, `ticket_number` (read-only gate check) | – |
| POST `tickets/reserve.php` | ticket.reserve | `seat_id`, `buyer_name?` | `ticket:reserved` |
| POST `tickets/sell.php` | ticket.sell | `seat_id`, `buyer_name?` (also converts a reservation of that seat into a sale) | `ticket:sold` |
| POST `tickets/release.php` | ticket.release | `ticket_id` (reservations only) | `ticket:released` |
| POST `tickets/cancel.php` | ticket.cancel | `ticket_id` (sold only; refund) | `ticket:cancelled` |
| POST `tickets/checkin.php` | ticket.checkin | `ticket_id` **or** `ticket_number` (concert must be live) | `ticket:checked_in` |

### Dashboard, categories
| Method & path | Perm | Notes |
|---|---|---|
| GET `dashboard/statistics.php?event_id=` | event.view | KPIs, per-category stats, 7-day trend, `version` (hash used by polling) |
| GET `dashboard/activity.php` | activity.view | `event_id?`, `limit?`, `after_id?`, `offset?`, `action?` |
| GET `categories/list.php` | event.view | – |
| POST `categories/update.php` | category.manage | `id`, `price`, `color?` → `category:updated` (future sales only) |

### Staff (administrator only, `staff.manage`)
| Method & path | Body | Emits |
|---|---|---|
| GET `staff/list.php` | `q?`, `role?`, `status?` | – |
| POST `staff/create.php` | `username`, `full_name`, `role`, `password` (≥12) | `staff:created` |
| POST `staff/update.php` | `id`, `full_name`, `role` | `staff:updated` |
| POST `staff/toggle_status.php` | `id`, `status` (`active`/`inactive`) | `staff:status_changed` |
| POST `staff/reset_password.php` | `id`, `password` | `staff:password_reset` |

Guards: you cannot deactivate yourself or change your own role, and the last active administrator cannot be demoted or deactivated.

### Reports (`report.view`)
GET `reports/sales.php`, `reports/attendance.php`, `reports/concerts.php`, `reports/staff.php` with optional `event_id`, `from`, `to` (YYYY-MM-DD, filters on sale date), `category`, `page`, `per_page`. Revenue is `SUM(price_at_sale)` over `sold` + `checked_in` tickets only.

## Ticket state machine
```mermaid
stateDiagram-v2
    [*] --> available
    available --> reserved: reserve
    available --> sold: sell
    reserved --> sold: sell (confirm payment)
    reserved --> available: release / concert ends
    sold --> available: cancel (manager, refund)
    sold --> checked_in: check-in (concert live)
    checked_in --> [*]
```
`available` is represented by the absence of an active ticket row; released/cancelled tickets stay in `tickets` with status `released` for history.
