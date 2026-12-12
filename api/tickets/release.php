<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'ticket.release', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    $r = TicketService::release(db(), $user, $eventId, v_int($in, 'ticket_id'));
    return ['status' => 200, 'message' => 'Reservation released; seat ' . $r['ticket']['seat_identifier'] . ' is available again.', 'data' => ['ticket' => $r['ticket'], 'activity' => $r['activity'], 'stats' => $r['stats']], 'event' => 'ticket:released'];
});
