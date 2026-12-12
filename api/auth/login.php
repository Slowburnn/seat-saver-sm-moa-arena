<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', false, function (array $_u, array $in): array {
    $username = (string) ($in['username'] ?? '');
    $password = (string) ($in['password'] ?? '');
    if (trim($username) === '' || $password === '' || strlen($username) > 120 || strlen($password) > 1024) {
        throw new ApiException(422, 'Enter your username and password.', ['username' => trim($username) === '' ? 'Required.' : null, 'password' => $password === '' ? 'Required.' : null]);
    }
    $user = AuthService::login(db(), $username, $password);
    return [
        'message' => 'Welcome back, ' . ($user['full_name'] ?: $user['username']) . '.',
        'data' => ['user' => $user, 'csrf_token' => csrf_token(), 'redirect' => 'dashboard.php'],
        'event' => 'auth:login',
    ];
});
