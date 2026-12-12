<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'staff.manage', function (array $user, array $in): array {
    $status = v_enum($in, 'status', ['active', 'inactive']);
    $s = StaffService::setStatus(db(), $user, v_int($in, 'id'), $status);
    return ['message' => "Account {$s['username']} is now {$status}.", 'data' => ['staff' => $s], 'event' => 'staff:status_changed'];
});
