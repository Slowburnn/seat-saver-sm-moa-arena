<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'event.view', function (array $user, array $in): array {
    $f = ['archived' => in_array($in['archived'] ?? '0', ['0', '1', 'all'], true) ? $in['archived'] ?? '0' : '0',
          'status' => in_array($in['status'] ?? '', ['scheduled', 'live', 'ended'], true) ? $in['status'] : '',
          'q' => trim((string) ($in['q'] ?? '')), 'from' => v_date($in, 'from', false), 'to' => v_date($in, 'to', false)];
    $items = EventService::list(db(), $f);
    return ['message' => count($items) . ' concert(s).', 'data' => ['items' => $items, 'default_event_id' => EventService::defaultEventId(db())]];
});
