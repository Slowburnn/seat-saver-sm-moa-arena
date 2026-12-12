<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'event.view', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    return ['message' => 'Statistics loaded.', 'data' => DashboardService::statistics(db(), $eventId)];
});
