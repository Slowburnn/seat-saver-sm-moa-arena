<?php
declare(strict_types=1);
require_once __DIR__ . '/app.php';

/** Returns the shared PDO connection (prepared statements only, exceptions on error). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = appConfig('db');
    foreach (['name', 'charset'] as $k) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $c[$k])) {
            throw new RuntimeException("Invalid database setting: {$k}");
        }
    }
    $dsn = $c['socket'] !== ''
        ? "mysql:unix_socket={$c['socket']};dbname={$c['name']};charset={$c['charset']}"
        : "mysql:host={$c['host']};port=" . (int) $c['port'] . ";dbname={$c['name']};charset={$c['charset']}";
    $pdo = new PDO($dsn, (string) $c['user'], (string) $c['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (preg_match('/^[+-]\d{2}:\d{2}$/', (string) $c['timezone'])) {
        $pdo->exec("SET time_zone = '{$c['timezone']}'");
    }
    return $pdo;
}
