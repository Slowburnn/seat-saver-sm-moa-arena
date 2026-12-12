<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

api_endpoint('POST', 'ticket.checkin', function (array $user, array $in): array {
    $eventId = v_int($in, 'event_id');
    $r = TicketService::checkIn(db(), $user, $eventId, v_int($in, 'ticket_id', 1, PHP_INT_MAX, false), isset($in['ticket_number']) ? (string) $in['ticket_number'] : null);
    return ['status' => 200, 'message' => 'Ticket ' . $r['ticket']['ticket_number'] . ' checked in at ' . $r['ticket']['seat_identifier'] . '.', 'data' => ['ticket' => $r['ticket'], 'activity' => $r['activity'], 'stats' => $r['stats']], 'event' => 'ticket:checked_in'];
});
