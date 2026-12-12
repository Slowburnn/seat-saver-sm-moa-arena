<?php
declare(strict_types=1);

/**
 * Application settings. Precedence: environment variable > config/config.local.php > default.
 * Copy config/config.local.php.example to config/config.local.php for local XAMPP values.
 * config.local.php is git-ignored and denied by config/.htaccess.
 */
function appConfig(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $defaults = [
            'db' => [
                'host' => '127.0.0.1', 'port' => 3306, 'socket' => '', 'name' => 'seat_saver',
                'user' => 'root', 'password' => '', 'charset' => 'utf8mb4', 'timezone' => '+08:00',
            ],
            'app' => ['debug' => false, 'timezone' => 'Asia/Manila', 'name' => 'Seat Saver'],
            'session' => ['name' => 'seat_saver_sid', 'idle_timeout' => 1800, 'absolute_timeout' => 28800],
            'login' => ['max_failures_per_user' => 5, 'max_failures_per_ip' => 20, 'window_seconds' => 900],
            'poll_interval_seconds' => 15,
        ];
        $local = [];
        $path = __DIR__ . '/config.local.php';
        if (is_file($path)) {
            $loaded = require $path;
            if (!is_array($loaded)) {
                throw new RuntimeException('config/config.local.php must return an array.');
            }
            $local = $loaded;
        }
        $config = array_replace_recursive($defaults, $local);
        $env = [
            'SEAT_SAVER_DB_HOST' => ['db', 'host'], 'SEAT_SAVER_DB_PORT' => ['db', 'port'],
            'SEAT_SAVER_DB_SOCKET' => ['db', 'socket'], 'SEAT_SAVER_DB_NAME' => ['db', 'name'],
            'SEAT_SAVER_DB_USER' => ['db', 'user'], 'SEAT_SAVER_DB_PASSWORD' => ['db', 'password'],
            'SEAT_SAVER_DB_CHARSET' => ['db', 'charset'], 'SEAT_SAVER_DEBUG' => ['app', 'debug'], 'SEAT_SAVER_IDLE_TIMEOUT' => ['session', 'idle_timeout'],
        ];
        foreach ($env as $name => [$section, $item]) {
            $value = getenv($name);
            if ($value !== false) {
                $config[$section][$item] = $value;
            }
        }
        $config['app']['debug'] = filter_var($config['app']['debug'], FILTER_VALIDATE_BOOLEAN);
    }
    if ($key === null) {
        return $config;
    }
    $node = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return $default;
        }
        $node = $node[$part];
    }
    return $node;
}
