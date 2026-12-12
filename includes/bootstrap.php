<?php
declare(strict_types=1);

define('SEAT_SAVER_ROOT', dirname(__DIR__));
require_once SEAT_SAVER_ROOT . '/config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';

date_default_timezone_set((string) appConfig('app.timezone'));
spl_autoload_register(static function (string $class): void {
    $file = SEAT_SAVER_ROOT . '/services/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
