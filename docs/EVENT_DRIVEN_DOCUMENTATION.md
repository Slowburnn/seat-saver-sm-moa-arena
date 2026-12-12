# Event-Driven Programming in Seat Saver

Everything below describes code that exists in this repository (file names in *italics*).

## 1. Concepts → where they are implemented
| Concept | Implementation |
|---|---|
| **Event generation** | (a) DOM events: `click`, `submit`, `input`, `change`, `hashchange`, `visibilitychange` handlers in *assets/js/views/\*.js* and *app.js*. (b) **Business events**: names like `ticket:sold` returned by the server in the response field `event` (*includes/helpers.php* → `api_endpoint`), then dispatched by *core/actions.js* `publish()`. |
| **Event dispatching** | `EventBus` in *assets/js/core/eventbus.js*: `on`, `once`, `off`, `emit`, `observe`, `listenerCount`. |
| **Event listeners** | All business listeners are registered in one file, *assets/js/listeners.js*, as small named functions. |
| **Multiple handlers per event** | Each `ticket:*` event has **7 listeners** (see §3). Verified by the UI test and visible live in the *Event bus monitor* card ("ticket:sold — 7 listeners"). |
| **Asynchronous communication** | `fetch()` through *core/api.js*; no page reloads for login, logout, CRUD, sales, reports. |
| **Event-driven UI updates** | Views never update themselves after a write; they subscribe to events and re-render from the payload. |
| **Backend event processing** | PHP validates, runs the DB transaction, writes the `activity_logs` row *inside the same transaction*, then names the event in the response. |
| **Separation of concerns** | `services/*` (rules + SQL) ⟂ `api/*` (HTTP) ⟂ `core/actions.js` (calls + publish) ⟂ `listeners.js` (reactions) ⟂ `views/*` (rendering). |
| **Error handling** | `EventBus` isolates failing listeners; `system:error` is the single place errors are shown. |
| **Persistent recording** | `activity_logs` (who/what/when), `attendance`, `tickets`. |

## 2. The dispatcher (`EventBus`)
- `on(name, fn)` returns an *unsubscribe* function. Subscribing the **same function twice to the same event is ignored** (no duplicate subscriptions).
- `emit(name, data)` calls listeners **in registration order** on a copy of the list (a listener may unsubscribe during dispatch). Each call is wrapped in `try/catch`; promise-returning listeners are adopted with `Promise.resolve(...).catch(...)`. A failure is reported through `onError` and **never stops the other listeners**. `app.js` routes `onError` to `system:error` (guarding against recursion).
- `observe(fn)` is an instrumentation hook (not a listener) used by the monitor card.
- Unit-tested in *tests/ui/eventbus.test.mjs* (11 tests: ordering, payloads, isolation, async rejection, thenables, `once`, `off`, no duplicates, self-unsubscribe, observers).

### Event catalogue
| Domain | Events |
|---|---|
| Authentication | `auth:login`, `auth:logout`, `auth:session_expired` |
| Concerts | `event:created`, `event:updated`, `event:started`, `event:ended`, `event:archived`, `event:deleted`, `event:selected` (UI selection) |
| Tickets | `ticket:reserved`, `ticket:sold`, `ticket:released`, `ticket:cancelled`, `ticket:checked_in` |
| Staff / config | `staff:created`, `staff:updated`, `staff:status_changed`, `staff:password_reset`, `category:updated` |
| System | `system:error`, `system:notification`, `system:data_updated`, `ui:new_event_requested` |

**Rule:** a business event is emitted only after the server answered `success: true`. Nothing is marked sold optimistically; the confirmation dialog keeps a spinner while the request runs (`ui.confirmRun`).

## 3. Scenario: selling a ticket
1. The user clicks a seat chip → `click` handler selects it; clicks **Sell ticket** (*views/seats.js*).
2. `actions.confirmAndRun()` opens a SweetAlert2 confirmation; on *Confirm* it sends `POST api/tickets/sell.php` **inside the dialog** (spinner).
3. PHP (`api_endpoint`) checks session, permission `ticket.sell`, CSRF.
4. `TicketService::sell()` opens a transaction, takes a shared lock on the concert row, **inserts** the ticket (the unique index `(event_id, active_seat_id)` decides the winner of a race; the loser gets 409), logs `ticket:sold` in `activity_logs`, commits.
5. After the commit, the service reads fresh `stats` (SQL aggregates). A failure after this point cannot undo the sale.
6. The response: `{"success":true,"message":"Ticket … sold …","data":{ticket,activity,stats},"event":"ticket:sold"}`.
7. `actions.publish()` calls `bus.emit('ticket:sold', data)`.
8. Seven listeners run, in this order (*listeners.js*):

| # | Listener | Reaction |
|---|---|---|
| 1 | `syncState` | stores the server's fresh `stats` |
| 2 | `updateAvailability` | patches the seat chip to *sold*, refreshes arena map and availability bars |
| 3 | `updateRevenue` | KPI cards + revenue-by-category |
| 4 | `updateDashboard` | hero header, 7-day trend, attendance donut |
| 5 | `recordActivity` | prepends the persisted activity row to the log |
| 6 | `refreshTickets` | reloads the ticket register if it is open |
| 7 | `showNotification` | success toast |

9. The monitor card shows `ticket:sold · 7 listeners`.

```mermaid
sequenceDiagram
    actor U as Staff
    participant V as seats.js (DOM handler)
    participant A as actions.js
    participant S as PHP api/tickets/sell.php
    participant D as MariaDB
    participant B as EventBus
    participant L as 7 listeners
    U->>V: click "Sell ticket"
    V->>A: confirmAndRun(sell)
    A->>U: SweetAlert2 confirm
    U->>A: Confirm
    A->>S: fetch POST (CSRF)
    S->>S: session, RBAC, validation
    S->>D: BEGIN; INSERT ticket; INSERT activity_logs; COMMIT
    D-->>S: ok (or duplicate-key → 409)
    S-->>A: {success, data, event:"ticket:sold"}
    A->>B: emit("ticket:sold", data)
    B->>L: syncState, updateAvailability, updateRevenue, updateDashboard, recordActivity, refreshTickets, showNotification
    L-->>U: seat turns sold, KPIs/revenue/activity update, toast
```
If step 4 fails (seat already sold), the response is `409`, **no** `ticket:sold` is emitted, `system:error` shows the message and its second listener emits `system:data_updated` so the stale screen re-syncs (covered by the UI test "selling an already-sold seat…").

## 4. Other flows
- **Login:** submit → `preventDefault` → SweetAlert loading → `POST auth/login.php` → `auth:login` → listeners: welcome dialog, delayed redirect. Errors → `system:error`.
- **Logout:** click → SweetAlert confirm → protected `POST auth/logout.php` (GET is rejected with 405) → `auth:logout` → success dialog + redirect.
- **Session expiry:** any API call returning `401 session_expired` makes *api.js* emit `auth:session_expired` once → polling stops, dialog, redirect to login.
- **Concert start:** `event:started` has 4 listeners: reload concert list, re-render dashboard from the included `stats` (so check-in buttons appear), toast, refresh activity.

## What is immediate, polled, or pushed
| Update | Mechanism |
|---|---|
| Your own sale/check-in/etc. | **Immediate** (from the confirmed response → event → listeners). |
| Another user's changes | **Polled** every `poll_interval_seconds` (15 s) via `GET dashboard/statistics.php`; a `version` hash avoids re-rendering when nothing changed; polling pauses while the tab is hidden; a response that started before one of your own writes is discarded; failures show *"Offline — retrying"* after which it recovers by itself. When the hash changes, `system:data_updated` is emitted and listeners refresh dashboard, seat grid, tickets and activity. |
| **Server push** | **Not implemented** (no WebSockets/SSE). Polling was chosen because XAMPP's Apache + PHP-FPM/mod_php would tie up a worker per open SSE connection. Seat Saver is therefore *near-real-time across users*, real-time for the acting user. |

## Backend "domain events" (design note)
The PHP side has no listener framework. Instead the **activity log is the durable event record**: each service writes its `activity_logs` row in the *same transaction* as the state change (all or nothing), and the HTTP response names the event for the browser. Because secondary work (statistics read, notification) happens after `COMMIT`, a failing secondary step can never make a committed sale look failed.
