<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'ticket.cancel', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    $r = TicketService::cancel(db(), $user, $eventId, v_int($in, 'ticket_id'));
    return ['status' => 200, 'message' => 'Ticket ' . $r['ticket']['ticket_number'] . ' cancelled and removed from revenue.', 'data' => ['ticket' => $r['ticket'], 'activity' => $r['activity'], 'stats' => $r['stats']], 'event' => 'ticket:cancelled'];
});
