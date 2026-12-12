<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'staff.manage', function (array $user, array $in): array {
    $s = StaffService::update(db(), $user, $in);
    return ['message' => "Account {$s['username']} updated.", 'data' => ['staff' => $s], 'event' => 'staff:updated'];
});
