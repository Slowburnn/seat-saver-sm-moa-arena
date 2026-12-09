<?php
declare(strict_types=1);

/**
 * Loads local XAMPP values from config.local.php when an environment value is
 * not available. Environment variables always take precedence.
 *
 * @return array<string, string|int|null>
 */
function seatSaverDatabaseSettings(): array
{
    $localPath = __DIR__ . '/config.local.php';
    $local = [];
    if (is_file($localPath)) {
        $local = require $localPath;
        if (!is_array($local)) {
            throw new RuntimeException('config.local.php must return a PHP array.');
        }
    }

    $setting = static function (string $environment, string $key, mixed $default = null) use ($local): mixed {
        $environmentValue = getenv($environment);
        if ($environmentValue !== false) {
            return $environmentValue;
        }
        return array_key_exists($key, $local) ? $local[$key] : $default;
    };

    return [
        'host' => trim((string) $setting('SEAT_SAVER_DB_HOST', 'host', '')),
        'socket' => trim((string) $setting('SEAT_SAVER_DB_SOCKET', 'socket', '')),
        'name' => trim((string) $setting('SEAT_SAVER_DB_NAME', 'name', '')),
        'user' => (string) $setting('SEAT_SAVER_DB_USER', 'user', ''),
        'password' => $setting('SEAT_SAVER_DB_PASSWORD', 'password'),
        'port' => (int) $setting('SEAT_SAVER_DB_PORT', 'port', 3306),
        'charset' => trim((string) $setting('SEAT_SAVER_DB_CHARSET', 'charset', 'utf8mb4')),
    ];
}

/**
 * Opens the configured MariaDB/MySQL database through PDO.
 * Import database.sql before starting the application.
 */
function seatSaverDatabase(): PDO
{
    static $database = null;
    if ($database instanceof PDO) {
        return $database;
    }

    $settings = seatSaverDatabaseSettings();
    $host = $settings['host'];
    $socket = $settings['socket'];
    $name = $settings['name'];
    $user = $settings['user'];
    $password = $settings['password'];
    $port = $settings['port'];
    $charset = $settings['charset'];

    if (($host === '' && $socket === '') || $name === '' || $user === '' || $password === null) {
        throw new RuntimeException('Seat Saver database settings are incomplete. Copy config.local.php.example to config.local.php and review XAMPP.md.');
    }
    if ($port < 1 || $port > 65535) {
        throw new RuntimeException('SEAT_SAVER_DB_PORT must be a valid TCP port.');
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $charset)) {
        throw new RuntimeException('SEAT_SAVER_DB_CHARSET contains unsupported characters.');
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $name)) {
        throw new RuntimeException('SEAT_SAVER_DB_NAME contains unsupported characters.');
    }

    $dsn = $socket !== ''
        ? "mysql:unix_socket={$socket};dbname={$name};charset={$charset}"
        : "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

    try {
        $database = new PDO(
            $dsn,
            $user,
            (string) $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $error) {
        throw new RuntimeException('Seat Saver could not connect to the configured MariaDB/MySQL database. Check config.local.php or MARIADB.md.', previous: $error);
    }

    return $database;
}
