<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'event.manage', function (array $user, array $in): array {
    $ev = EventService::create(db(), $user, $in);
    return ['status' => 201, 'message' => "Concert \"{$ev['event_name']}\" created.", 'data' => ['event' => $ev], 'event' => 'event:created'];
});
