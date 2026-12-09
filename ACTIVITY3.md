# IT307 Activity 3 — Seat Saver Concert Sale Event Flow

## System information

- **System name:** Seat Saver — SM MOA Arena Concert Operations
- **Selected action:** Staff clicks **Sell ticket** for an available category-colored arena seat.
- **Event:** `ticket:sold`

## Event flow

`USER ACTION: Sell ticket` → `EVENT: ticket:sold` → **multiple responses** → `anonymous/lambda handler`

The existing Seat Saver action now represents a concert ticket sale. PHP changes the selected seat from `available` to `reserved`, identifies its ticket category and price, records the sale in the event ledger, calculates gross revenue, and returns an event payload to the browser. JavaScript dispatches the event to multiple registered handlers.

## Multiple handlers

| Handler | Response |
| --- | --- |
| Handler 1 — ticket audit | Logs the category, seat ID, and ticket price. |
| Handler 2 — revenue dashboard | Refreshes the gross-revenue summary using the event data. |
| Handler 3 — sale confirmation | Displays a user-facing confirmation for the selected ticket. |
| Anonymous/lambda handler | Logs `Lambda — new concert sale detected!` with the complete sale data. |

## Event data

The PHP API sends `seatId`, `category`, `price`, `eventTitle`, `staffUser`, `soldCount`, and `grossRevenue`. This includes more than the required two related pieces of event data.

## New concert-management features

- Editable concert title, date, and start time while the event is scheduled.
- Scheduled, live, and ended show states.
- 15,000-seat SM MOA Arena reference map with VIP 1–3, Lower Box A/B, Upper Box, and General Admission sections.
- Reference-plan pricing: VIP ₱3,590–₱4,100, Lower Box ₱1,990–₱2,690, Upper Box ₱1,350, and General Admission ₱600.
- Availability and revenue table grouped by ticket category.
- Attendance and occupancy metrics for gate operations.

## Reflection

This implementation demonstrates **one event producing multiple responses** because a single `ticket:sold` emission is delivered to audit, revenue, confirmation, and lambda handlers. Event data travels with the event so each response can use the ticket category, price, event identity, staff member, and updated revenue rather than relying on unrelated global state.
