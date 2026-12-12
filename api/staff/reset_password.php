<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'staff.manage', function (array $user, array $in): array {
    $id = v_int($in, 'id');
    StaffService::resetPassword(db(), $user, $id, (string) ($in['password'] ?? ''));
    return ['message' => 'Password reset. The staff member can sign in with the new password.', 'data' => ['id' => $id], 'event' => 'staff:password_reset'];
});
