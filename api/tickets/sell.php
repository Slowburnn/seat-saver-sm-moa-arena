<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'ticket.sell', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    $buyer = v_string($in, 'buyer_name', 2, 150, false);
    $r = TicketService::sell(db(), $user, $eventId, v_int($in, 'seat_id'), $buyer);
    return ['status' => 201, 'message' => 'Ticket ' . $r['ticket']['ticket_number'] . ' sold for ' . $r['ticket']['seat_identifier'] . '.', 'data' => ['ticket' => $r['ticket'], 'activity' => $r['activity'], 'stats' => $r['stats']], 'event' => 'ticket:sold'];
});
