-- Seat Saver MariaDB / MySQL schema
-- This script creates the application database and its initial schema.
-- Password hashes are created with PHP password_hash() by tools/create_staff_user.php.

CREATE DATABASE IF NOT EXISTS seat_saver
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE seat_saver;

CREATE TABLE IF NOT EXISTS staff_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'house_manager',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_users_username (username)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Local demonstration account. Change this password after first sign-in.
-- Username: housemanager
-- Password: seat-saver-demo
INSERT IGNORE INTO staff_users (username, password_hash, role)
VALUES (
    'housemanager',
    '$2y$10$WgxxNsKw/BtEpKx40IDu/OHJD/9AIdOu/gcysim52wmjiAOytrN.6',
    'house_manager'
);

-- Persistent concert state. This keeps sold, checked-in, and released seats
-- available after logout and across different staff sessions.
CREATE TABLE IF NOT EXISTS seat_saver_state (
    state_id TINYINT UNSIGNED NOT NULL,
    state_json LONGTEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (state_id),
    CONSTRAINT chk_seat_saver_state_singleton CHECK (state_id = 1)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
