# Validation notes

## Activity 3 event-driven enhancement

The reservation flow was enhanced with a JavaScript delegate-style event bus. A successful PHP `reserve` action returns a `seat:reserved` event with seat ID, status, virtual time, event time, staff username, reserved count, and available count. The browser emits that event to three named handlers and an anonymous arrow-function/lambda handler. `node --check assets/app.js` passed, and the required implementation/documentation files were verified as non-empty.

## PHP syntax validation

PHP syntax checking was attempted with `php -l`, but the current sandbox does not include a PHP runtime (`php: No such file or directory`). Run the existing PHP checks in the target XAMPP installation before submission. The edit is limited to the existing API response path and preserves the existing PHP control flow.

## MariaDB schema import

The corrected `database.sql` file was imported into a new MariaDB 10.11 database. The server accepted the schema without syntax errors and produced the expected `staff_users` table with a `BIGINT UNSIGNED AUTO_INCREMENT` primary key, `utf8mb4_unicode_ci` collation, an InnoDB engine, and the unique username index.

## Password-hash authentication workflow

The saved `tools/create_staff_user.php` script connected through PDO MySQL, generated a PHP password hash, and created the `housemanager` test account. A rejected password remained blocked; the correct password produced a `303` sign-in redirect. The authenticated session then completed a CSRF-protected reservation request, and the test database showed that `last_login_at` was updated after successful authentication.

## XAMPP local configuration workflow

The `config.local.php` fallback was tested with every `SEAT_SAVER_DB_*` environment variable removed. It supplied the MariaDB socket, database name, user, password, port, and charset correctly; a staff account was then created through the saved setup script and the no-environment PHP server completed a successful `303` staff sign-in. A second test confirmed that an explicitly set environment value overrides the matching local configuration value.

## Default account SQL seed

`database.sql` was imported into a fresh MariaDB database and created the requested `housemanager` account with the `house_manager` role. The stored hash successfully passed PHP `password_verify('seat-saver-demo', $hash)`, confirming that the imported default password works without storing it as plaintext in the user table.
