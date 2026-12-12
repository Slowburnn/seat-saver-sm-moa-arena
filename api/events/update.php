<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'event.manage', function (array $user, array $in): array {
    $ev = EventService::update(db(), $user, $in);
    return ['message' => 'Concert details saved.', 'data' => ['event' => $ev], 'event' => 'event:updated'];
});
