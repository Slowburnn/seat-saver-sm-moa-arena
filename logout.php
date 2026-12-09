<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
startSeatSaverSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(405);
    exit('Invalid sign-out request.');
}

logoutStaff();
header('Location: login.php?status=signed_out', true, 303);
exit;
