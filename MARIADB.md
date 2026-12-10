# MariaDB / MySQL setup

Seat Saver uses a MariaDB or MySQL database through PHP PDO. Import `database.sql` through phpMyAdmin or the MySQL client; the script creates and selects the `seat_saver` database, creates the required tables, and seeds a default local staff account. Configure the PHP process with the database environment variables before starting the application.

The `seat_saver_state` table stores the concert state as the application source of truth. Sold seats, checked-in seats, released seats, event scheduling changes, show status, activity history, and revenue metrics are saved to MariaDB after each command. This means the sold-ticket data remains available after a staff member signs out, closes the browser, or signs in again from another session.

| Variable | Example | Required |
| --- | --- | --- |
| `SEAT_SAVER_DB_HOST` | `127.0.0.1` | Yes, unless a Unix socket is used |
| `SEAT_SAVER_DB_PORT` | `3306` | No; defaults to `3306` |
| `SEAT_SAVER_DB_SOCKET` | `/run/mysqld/mysqld.sock` | Optional; takes precedence over host and port |
| `SEAT_SAVER_DB_NAME` | `seat_saver` | Yes |
| `SEAT_SAVER_DB_USER` | `seat_saver_app` | Yes |
| `SEAT_SAVER_DB_PASSWORD` | A unique secret | Yes |
| `SEAT_SAVER_DB_CHARSET` | `utf8mb4` | No; defaults to `utf8mb4` |

## Import and first sign-in

First, import `database.sql` into the selected `seat_saver` database. The script uses MariaDB/MySQL syntax, including `BIGINT UNSIGNED AUTO_INCREMENT`, `ENGINE=InnoDB`, `DEFAULT CHARSET=utf8mb4`, and a unique username key.

After import, use the local demonstration account below to sign in:

| Field | Value |
| --- | --- |
| Username | `housemanager` |
| Password | `seat-saver-demo` |

The password is stored in `database.sql` only as a PHP-generated `password_hash()` value. Change the local demonstration password after first sign-in with the staff-user script:

```bash
php tools/create_staff_user.php housemanager 'choose-a-unique-12-character-password'
```

The script produces a PHP `password_hash()` value and inserts or updates the account with a parameterized query. The application reads that account by username and checks the hash with `password_verify()` during login.

> The default account is for local demonstration only. Change or remove it before shared use, keep a real `.env` or `config.local.php` outside source control, use a least-privilege database account, and serve the finished application through HTTPS.
