-- Seat Saver MariaDB / MySQL schema
-- Import this file into the selected database before running the PHP application.
-- Password hashes are created with PHP password_hash() by tools/create_staff_user.php.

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
