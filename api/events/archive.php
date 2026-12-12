<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'event.manage', function (array $user, array $in): array {
    $ev = EventService::archive(db(), $user, v_int($in, 'id'));
    return ['message' => 'Concert archived. Its sales and attendance history is preserved.', 'data' => ['event' => $ev], 'event' => 'event:archived'];
});
