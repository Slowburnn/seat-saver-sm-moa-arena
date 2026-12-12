<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

// Lightweight session probe / keep-alive used by the dashboard.
api_endpoint('GET', null, function (array $user): array {
    return ['message' => 'Session active.', 'data' => ['user' => $user, 'csrf_token' => csrf_token(), 'permissions' => role_permissions()[$user['role']] ?? [], 'role_label' => role_labels()[$user['role']] ?? $user['role']]];
});
