# Entity Relationship Diagram

Generated from the live schema by `php tools/generate_erd.php` (database `seat_saver_test`). Do not edit by hand; regenerate after any schema change.

```mermaid
erDiagram
    events |o--o{ activity_logs : "event_id"
    staff_users |o--o{ activity_logs : "user_id"
    staff_users |o--o{ attendance : "checked_in_by"
    tickets ||--o| attendance : "ticket_id"
    staff_users |o--o{ events : "created_by"
    ticket_categories ||--o{ seats : "category_id"
    events ||--o{ tickets : "event_id"
    seats ||--o{ tickets : "seat_id"
    staff_users |o--o{ tickets : "sold_by"
    activity_logs {
        bigint id PK
        bigint user_id FK
        int event_id FK
        varchar action
        varchar tone
        varchar description
        timestamp created_at
    }
    attendance {
        bigint id PK
        bigint ticket_id FK,UK
        bigint checked_in_by FK
        datetime checked_in_at
    }
    events {
        int id PK
        varchar event_name
        varchar venue
        date event_date
        time start_time
        enum status
        tinyint is_archived
        datetime started_at
        datetime ended_at
        bigint created_by FK
        timestamp created_at
        timestamp updated_at
    }
    login_attempts {
        bigint id PK
        varchar username
        varchar ip_address
        timestamp attempted_at
    }
    seats {
        int id PK
        tinyint category_id FK
        varchar section
        smallint seat_row
        smallint seat_number
        varchar seat_identifier UK
        timestamp created_at
    }
    staff_users {
        bigint id PK
        varchar username UK
        varchar password_hash
        varchar full_name
        varchar role
        enum status
        timestamp created_at
        timestamp updated_at
        timestamp last_login_at
    }
    tickets {
        bigint id PK
        int event_id FK
        int seat_id FK
        varchar ticket_number UK
        enum status
        decimal price_at_sale
        varchar buyer_name
        bigint sold_by FK
        datetime sold_at
        datetime checked_in_at
        datetime released_at
        int active_seat_id "generated"
        timestamp created_at
        timestamp updated_at
    }
    ticket_categories {
        tinyint id PK
        varchar category_key UK
        varchar category_name
        varchar short_name
        decimal price
        int capacity
        char color
        tinyint sort_order
        timestamp created_at
    }
```

## Relationships and cardinalities

| Parent (1) | Child (many) | Foreign key | On delete | Meaning |
|---|---|---|---|---|
| events | activity_logs | activity_logs.event_id → events.id | SET NULL | A concert has many logged actions |
| staff_users | activity_logs | activity_logs.user_id → staff_users.id | SET NULL | A staff member performs many logged actions |
| staff_users | attendance | attendance.checked_in_by → staff_users.id | SET NULL | A staff member scans many tickets |
| tickets | attendance | attendance.ticket_id → tickets.id | RESTRICT | A ticket has at most one attendance record (UNIQUE) |
| staff_users | events | events.created_by → staff_users.id | SET NULL | A staff member creates many concerts |
| ticket_categories | seats | seats.category_id → ticket_categories.id | RESTRICT | A category contains many seats |
| events | tickets | tickets.event_id → events.id | RESTRICT | A concert has many tickets (one per sold/reserved seat) |
| seats | tickets | tickets.seat_id → seats.id | RESTRICT | A physical seat can be ticketed in many concerts (one active ticket per concert) |
| staff_users | tickets | tickets.sold_by → staff_users.id | SET NULL | A staff member sells many tickets |

`login_attempts` is intentionally unrelated to other tables (throttling data keyed by username/IP, kept even for unknown usernames).

## Key constraints that protect the business rules

- `tickets.uq_event_active_seat (event_id, active_seat_id)`: the same seat cannot be sold twice for the same concert. `active_seat_id` is a generated column that is `seat_id` while the ticket is reserved/sold/checked-in and `NULL` once released, so a released seat can be sold again while history is kept.
- `tickets.uq_ticket_number`: ticket numbers are unique.
- `attendance.uq_attendance_ticket`: a ticket can be checked in only once.
- `seats.uq_seat_identifier` and `uq_seat_position`: 15,000 unique seats.
- `tickets.price_at_sale` freezes the price when sold, so later price changes never alter historical revenue.
