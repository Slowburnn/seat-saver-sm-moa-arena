<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('GET', 'ticket.validate', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    $r = TicketService::validate(db(), $eventId, v_string($in, 'ticket_number', 4, 40));
    return ['message' => $r['reason'], 'data' => $r];
});
