-- Seat Saver: SM MOA Arena Concert Operations -- relational schema (MariaDB 10.4+ / MySQL 8.0.16+)
-- Fresh install: import this file, then run `php tools/create_admin.php`.
-- Existing v1 install: import this file, then run `php tools/migrate_v1.php` (see MARIADB.md).
-- No default password exists. Create the first administrator with `php tools/create_admin.php`.

CREATE DATABASE IF NOT EXISTS seat_saver DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE seat_saver;

-- v1 `staff_users` had (username, password_hash, role VARCHAR, created_at, last_login_at).
-- CREATE IF NOT EXISTS keeps old rows; tools/migrate_v1.php adds the new columns.
CREATE TABLE IF NOT EXISTS staff_users (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(150) NOT NULL DEFAULT '',
    role          VARCHAR(50)  NOT NULL DEFAULT 'ticket_staff',
    status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NOTE (upgrading from Seat Saver v1): this file leaves an existing v1 staff_users table untouched.
-- `php tools/migrate_v1.php` adds the new columns, maps the old role, deactivates the published demo account
-- and copies the old JSON concert state into the relational tables. Nothing is deleted.

CREATE TABLE IF NOT EXISTS ticket_categories (
    id            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_key  VARCHAR(20)  NOT NULL,
    category_name VARCHAR(60)  NOT NULL,
    short_name    VARCHAR(30)  NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    capacity      INT UNSIGNED NOT NULL,
    color         CHAR(7)      NOT NULL,
    sort_order    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_category_key (category_key),
    CONSTRAINT chk_category_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ticket_categories (category_key, category_name, short_name, price, capacity, color, sort_order) VALUES
 ('vip1',      'VIP 1',             'VIP 1',        4100.00, 1000, '#d4af37', 1),
 ('vip2',      'VIP 2',             'VIP 2',        3590.00, 1000, '#b99a32', 2),
 ('vip3',      'VIP 3',             'VIP 3',        3590.00, 1000, '#9f842c', 3),
 ('lower_a',   'Lower Box A',       'Lower Box A',  2690.00, 2500, '#66733b', 4),
 ('lower_b',   'Lower Box B',       'Lower Box B',  1990.00, 2500, '#7d8b49', 5),
 ('upper_box', 'Upper Box',         'Upper Box',    1350.00, 3000, '#2daeb1', 6),
 ('general',   'General Admission', 'Gen Ad',        600.00, 4000, '#178f94', 7);

-- Physical seats of the arena. Reused by every concert (venue inventory, not per event).
CREATE TABLE IF NOT EXISTS seats (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id     TINYINT UNSIGNED NOT NULL,
    section         VARCHAR(20)  NOT NULL,
    seat_row        SMALLINT UNSIGNED NOT NULL,
    seat_number     SMALLINT UNSIGNED NOT NULL,
    seat_identifier VARCHAR(30)  NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_seat_identifier (seat_identifier),
    UNIQUE KEY uq_seat_position (category_id, seat_row, seat_number),
    CONSTRAINT fk_seats_category FOREIGN KEY (category_id) REFERENCES ticket_categories(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_name  VARCHAR(150) NOT NULL,
    venue       VARCHAR(150) NOT NULL DEFAULT 'SM MOA Arena',
    event_date  DATE NOT NULL,
    start_time  TIME NOT NULL,
    status      ENUM('scheduled','live','ended') NOT NULL DEFAULT 'scheduled',
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    started_at  DATETIME NULL DEFAULT NULL,
    ended_at    DATETIME NULL DEFAULT NULL,
    created_by  BIGINT UNSIGNED NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_events_status (status, is_archived),
    KEY ix_events_date (event_date),
    CONSTRAINT fk_events_creator FOREIGN KEY (created_by) REFERENCES staff_users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A ticket row exists only once a seat is sold/reserved for an event.
-- Inventory "available" = seats with no ticket row (or a cancelled/released one is deleted -> see below).
-- Design note: 15,000 seats x many events would bloat a pre-generated table, so availability is derived.
-- Released tickets are kept for history with status 'released' and active_key = NULL, which frees the seat.
CREATE TABLE IF NOT EXISTS tickets (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id       INT UNSIGNED NOT NULL,
    seat_id        INT UNSIGNED NOT NULL,
    ticket_number  VARCHAR(30) NOT NULL,
    status         ENUM('reserved','sold','checked_in','released') NOT NULL,
    price_at_sale  DECIMAL(10,2) NOT NULL,
    buyer_name     VARCHAR(150) NULL,
    sold_by        BIGINT UNSIGNED NULL,
    sold_at        DATETIME NULL,
    checked_in_at  DATETIME NULL,
    released_at    DATETIME NULL,
    -- Equals seat_id while the ticket holds the seat; NULL once released. UNIQUE(event_id, active_seat_id)
    -- stops double-selling at the database level while still allowing re-sale after a release.
    active_seat_id INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'released', NULL, seat_id)) STORED,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_number (ticket_number),
    UNIQUE KEY uq_event_active_seat (event_id, active_seat_id),
    KEY ix_tickets_event_status (event_id, status),
    KEY ix_tickets_seat (seat_id),
    KEY ix_tickets_sold_by (sold_by),
    CONSTRAINT fk_tickets_event FOREIGN KEY (event_id) REFERENCES events(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_seat  FOREIGN KEY (seat_id)  REFERENCES seats(id)  ON DELETE RESTRICT,
    CONSTRAINT fk_tickets_staff FOREIGN KEY (sold_by)  REFERENCES staff_users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_ticket_price CHECK (price_at_sale >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id     BIGINT UNSIGNED NOT NULL,
    checked_in_by BIGINT UNSIGNED NULL,
    checked_in_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attendance_ticket (ticket_id),
    KEY ix_attendance_staff (checked_in_by),
    CONSTRAINT fk_attendance_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_attendance_staff  FOREIGN KEY (checked_in_by) REFERENCES staff_users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NULL,
    event_id    INT UNSIGNED NULL,
    action      VARCHAR(50) NOT NULL,
    tone        VARCHAR(20) NOT NULL DEFAULT 'info',
    description VARCHAR(500) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_activity_event (event_id, id),
    KEY ix_activity_user (user_id),
    KEY ix_activity_action (action),
    CONSTRAINT fk_activity_user  FOREIGN KEY (user_id)  REFERENCES staff_users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_activity_event FOREIGN KEY (event_id) REFERENCES events(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Additional table (genuinely needed): login throttling for brute-force protection.
CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username     VARCHAR(120) NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_attempts_user (username, attempted_at),
    KEY ix_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seat inventory: 15,000 seats generated in SQL (no PHP needed). Safe to re-run (INSERT IGNORE).
-- 50 seats per row. Identifier example: VIP1-R01-S01.
DROP PROCEDURE IF EXISTS seed_arena_seats;
DELIMITER //
CREATE PROCEDURE seed_arena_seats()
BEGIN
    DECLARE done INT DEFAULT 0;
    DECLARE c_id TINYINT UNSIGNED; DECLARE c_key VARCHAR(20); DECLARE c_cap INT;
    DECLARE cur CURSOR FOR SELECT id, category_key, capacity FROM ticket_categories ORDER BY sort_order;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;
    OPEN cur;
    cat_loop: LOOP
        FETCH cur INTO c_id, c_key, c_cap;
        IF done = 1 THEN LEAVE cat_loop; END IF;
        INSERT IGNORE INTO seats (category_id, section, seat_row, seat_number, seat_identifier)
        SELECT c_id, c_key,
               FLOOR((n.i - 1) / 50) + 1,
               ((n.i - 1) MOD 50) + 1,
               CONCAT(UPPER(REPLACE(c_key, '_', '')), '-R', LPAD(FLOOR((n.i - 1) / 50) + 1, 2, '0'), '-S', LPAD(((n.i - 1) MOD 50) + 1, 2, '0'))
        FROM (SELECT a.N + b.N * 10 + c.N * 100 + d.N * 1000 + 1 AS i
              FROM (SELECT 0 N UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) a,
                   (SELECT 0 N UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) b,
                   (SELECT 0 N UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) c,
                   (SELECT 0 N UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) d) n
        WHERE n.i <= c_cap;
    END LOOP;
    CLOSE cur;
END//
DELIMITER ;
CALL seed_arena_seats();
DROP PROCEDURE IF EXISTS seed_arena_seats;
