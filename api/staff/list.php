<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'staff.manage', function (array $user, array $in): array {
    $items = StaffService::list(db(), trim((string) ($in['q'] ?? '')) ?: null, in_array($in['role'] ?? '', array_keys(role_labels()), true) ? $in['role'] : null, in_array($in['status'] ?? '', ['active', 'inactive'], true) ? $in['status'] : null);
    return ['message' => count($items) . ' account(s).', 'data' => ['items' => $items, 'roles' => role_labels()]];
});
