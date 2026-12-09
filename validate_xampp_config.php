<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/database.php';

echo json_encode(seatSaverDatabaseSettings(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
