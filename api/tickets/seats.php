<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'ticket.view', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    EventService::find(db(), $eventId);
    return ['message' => 'Seats loaded.', 'data' => TicketService::seats(db(), $eventId, $in)];
});
