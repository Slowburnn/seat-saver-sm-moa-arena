# Seat Saver — SM MOA Arena Concert Operations

Seat Saver is an event-driven concert booking and revenue-management dashboard built with PHP, vanilla JavaScript, and MariaDB/MySQL. It models a 15,000-seat SM MOA Arena concert layout based on the supplied reference plan, with editable event details, color-coded ticket sections, scheduled/live/ended show states, per-section availability, attendance, and gross revenue.

## Core concept

Staff can prepare an event, edit the concert name/date/start time while it is scheduled, sell tickets from the arena map, scan tickets at the gate, start or end the concert, and monitor category performance. Ticket sales emit a `ticket:sold` event to multiple JavaScript handlers and an anonymous lambda for the Activity 3 event demonstration.

## Ticket categories

| Reference-plan section | Price | Capacity | Map color |
| --- | ---: | ---: | --- |
| VIP 1 | ₱4,100 | 1,000 | Brass gold |
| VIP 2 / VIP 3 | ₱3,590 | 2,000 combined | Gold |
| Lower Box A | ₱2,690 | 2,500 | Olive |
| Lower Box B | ₱1,990 | 2,500 | Green |
| Upper Box | ₱1,350 | 3,000 | Cyan |
| General Admission | ₱600 | 4,000 | Teal |

## Included behavior

| Feature | Implementation |
| --- | --- |
| SM MOA Arena layout | 15,000 individual ticket records presented through VIP 1–3, Lower Box A/B, Upper Box, and General Admission section tiles. |
| Editable concert event | Staff can update event title, date, and start time while the event is scheduled. |
| Show lifecycle | `scheduled → live → ended`; event details lock after the show starts. |
| Ticket lifecycle | `available → reserved/sold → checked_in`, with release returning a ticket to inventory. |
| Availability by section | Category table and reference-plan arena map show available, sold, and checked-in inventory. |
| Revenue dashboard | Gross revenue, tickets sold, attendance, occupancy, and revenue by category. |
| Event observer | PHP records schedule, sale, check-in, release, start, and end events in the session ledger. |
| Activity 3 event bus | One `ticket:sold` event carries seat, category, price, event, staff, sold count, and revenue data to three named handlers plus an anonymous lambda. |
| Staff login | MariaDB-backed password-hash authentication with session and CSRF protection. |

## Setup

Create a MariaDB/MySQL database and import `database.sql`. Configure the web-server process with the required environment variables or copy `config.local.php.example` to `config.local.php`, then run:

```bash
php tools/create_staff_user.php housemanager 'choose-a-unique-12-character-password'
php -S localhost:8000
```

Open `http://localhost:8000` and sign in with the staff account. See `MARIADB.md` for connection details.

## Project flow

`Staff sign-in → Edit concert schedule → Select category-colored seat → Sell ticket → Revenue handlers update dashboard → Check in at gate → Start/end concert → Review final metrics`
