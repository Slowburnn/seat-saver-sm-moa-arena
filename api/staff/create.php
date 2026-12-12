<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'staff.manage', function (array $user, array $in): array {
    $s = StaffService::create(db(), $user, $in);
    return ['status' => 201, 'message' => "Account {$s['username']} created.", 'data' => ['staff' => $s], 'event' => 'staff:created'];
});
