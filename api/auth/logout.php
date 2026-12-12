<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', null, function (array $user): array {
    AuthService::logout(db(), $user);
    return ['message' => 'You have been signed out.', 'data' => ['redirect' => 'login.php'], 'event' => 'auth:logout'];
}, true);   // keepSession: logout must be able to destroy the session
