<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'event.lifecycle', function (array $user, array $in): array {
    $ev = EventService::end(db(), $user, v_int($in, 'id'));
    return ['message' => 'The concert has ended. Final figures are available.', 'data' => ['event' => $ev, 'stats' => DashboardService::statistics(db(), $ev['id'])], 'event' => 'event:ended'];
});
