<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'activity.view', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id', 1, PHP_INT_MAX, false);
    $limit = min(100, max(1, (int) ($in['limit'] ?? 20)));
    $items = ActivityService::recent(db(), $eventId, $limit, (int) ($in['after_id'] ?? 0), isset($in['action']) ? (string) $in['action'] : null, max(0, (int) ($in['offset'] ?? 0)));
    return ['message' => 'Activity loaded.', 'data' => ['items' => $items]];
});
