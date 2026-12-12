<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'event.manage', function (array $user, array $in): array {
    $r = EventService::delete(db(), $user, v_int($in, 'id'));
    return ['message' => "Concert \"{$r['event_name']}\" deleted.", 'data' => $r, 'event' => 'event:deleted'];
});
