<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'report.view', function (array $user, array $in): array {
    $f = ['event_id' => v_int($in, 'event_id', 1, PHP_INT_MAX, false), 'from' => v_date($in, 'from', false), 'to' => v_date($in, 'to', false),
          'category' => isset($in['category']) ? (string) $in['category'] : null, 'page' => $in['page'] ?? 1, 'per_page' => $in['per_page'] ?? 25];
    return ['message' => 'Report generated.', 'data' => ReportService::attendance(db(), $f)];
});
