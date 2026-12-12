<?php
declare(strict_types=1);

/**
 * Ticket lifecycle (enforced here, in a transaction, never in the browser):
 *
 *   (no row = available) --reserve--> reserved --sell--> sold --check-in--> checked_in
 *   (no row = available) -----------sell-----------> sold
 *   reserved --release--> released (seat is available again)
 *   sold     --cancel (refund, manager+)--> released
 *   checked_in is final.   ended concerts accept no sales/releases/cancels.
 *
 * Double-selling is prevented twice: row locks + the UNIQUE(event_id, active_seat_id) index.
 */
final class TicketService
{
    private const T_SELECT = 'SELECT t.id, t.event_id, t.seat_id, t.ticket_number, t.status, t.price_at_sale, t.buyer_name, t.sold_at, t.checked_in_at, t.released_at, t.created_at,
        s.seat_identifier, s.section, s.seat_row, s.seat_number, c.category_key, c.short_name AS category_name, c.color, su.username AS sold_by_name
        FROM tickets t JOIN seats s ON s.id = t.seat_id JOIN ticket_categories c ON c.id = s.category_id LEFT JOIN staff_users su ON su.id = t.sold_by';

    /* ------------------------------------------------------------ queries */

    public static function categories(PDO $db): array
    {
        $rows = $db->query('SELECT id, category_key, category_name, short_name, price, capacity, color, sort_order FROM ticket_categories ORDER BY sort_order')->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['price'] = money($r['price']); $r['capacity'] = (int) $r['capacity']; }
        return $rows;
    }

    /** Paginated seat inventory with per-event status. Only one page is ever loaded into the browser. */
    public static function seats(PDO $db, int $eventId, array $f): array
    {
        [$page, $per, $off] = pagination($f, 100, 200);
        $where = ['1=1'];
        $a = [':e' => $eventId];
        if (!empty($f['category'])) { $where[] = 'c.category_key = :cat'; $a[':cat'] = (string) $f['category']; }
        if (!empty($f['q'])) { $where[] = 's.seat_identifier LIKE :q'; $a[':q'] = '%' . addcslashes(strtoupper((string) $f['q']), '%_\\') . '%'; }
        $status = $f['status'] ?? '';
        if ($status === 'available') { $where[] = 't.id IS NULL'; }
        elseif (in_array($status, ['reserved', 'sold', 'checked_in'], true)) { $where[] = 't.status = :st'; $a[':st'] = $status; }
        $from = 'FROM seats s JOIN ticket_categories c ON c.id = s.category_id
                 LEFT JOIN tickets t ON t.event_id = :e AND t.active_seat_id = s.id WHERE ' . implode(' AND ', $where);
        $cnt = $db->prepare('SELECT COUNT(*) ' . $from);
        $cnt->execute($a);
        $total = (int) $cnt->fetchColumn();
        $st = $db->prepare("SELECT s.id, s.seat_identifier, s.seat_row, s.seat_number, c.category_key, c.short_name AS category_name, c.price, c.color,
                COALESCE(t.status, 'available') AS status, t.id AS ticket_id, t.ticket_number {$from} ORDER BY s.id LIMIT {$per} OFFSET {$off}");
        $st->execute($a);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id']; $r['price'] = money($r['price']);
            $r['seat_row'] = (int) $r['seat_row']; $r['seat_number'] = (int) $r['seat_number'];
            $r['ticket_id'] = $r['ticket_id'] !== null ? (int) $r['ticket_id'] : null;
        }
        return ['items' => $rows, 'page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => max(1, (int) ceil($total / $per))];
    }

    public static function list(PDO $db, int $eventId, array $f): array
    {
        [$page, $per, $off] = pagination($f, 15, 100);
        $where = ['t.event_id = :e'];
        $a = [':e' => $eventId];
        $status = $f['status'] ?? '';
        if (in_array($status, ['reserved', 'sold', 'checked_in', 'released'], true)) { $where[] = 't.status = :st'; $a[':st'] = $status; }
        if (!empty($f['category'])) { $where[] = 'c.category_key = :cat'; $a[':cat'] = (string) $f['category']; }
        if (!empty($f['q'])) {
            $where[] = '(t.ticket_number LIKE :q OR s.seat_identifier LIKE :q OR t.buyer_name LIKE :q)';
            $a[':q'] = '%' . addcslashes((string) $f['q'], '%_\\') . '%';
        }
        $w = implode(' AND ', $where);
        $cnt = $db->prepare("SELECT COUNT(*) FROM tickets t JOIN seats s ON s.id = t.seat_id JOIN ticket_categories c ON c.id = s.category_id WHERE {$w}");
        $cnt->execute($a);
        $total = (int) $cnt->fetchColumn();
        $st = $db->prepare(self::T_SELECT . " WHERE {$w} ORDER BY t.id DESC LIMIT {$per} OFFSET {$off}");
        $st->execute($a);
        return ['items' => array_map([self::class, 'cast'], $st->fetchAll()), 'page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => max(1, (int) ceil($total / $per))];
    }

    public static function findById(PDO $db, int $id): array
    {
        $st = $db->prepare(self::T_SELECT . ' WHERE t.id = :id');
        $st->execute([':id' => $id]);
        $r = $st->fetch();
        if (!$r) { throw new ApiException(404, 'Ticket not found.'); }
        return self::cast($r);
    }

    public static function findByNumber(PDO $db, int $eventId, string $number): array
    {
        $st = $db->prepare(self::T_SELECT . ' WHERE t.event_id = :e AND t.ticket_number = :n');
        $st->execute([':e' => $eventId, ':n' => strtoupper(trim($number))]);
        $r = $st->fetch();
        if (!$r) { throw new ApiException(404, 'No ticket with that number exists for this concert.'); }
        return self::cast($r);
    }

    /** Read-only gate check: tells the scanner what would happen without changing anything. */
    public static function validate(PDO $db, int $eventId, string $number): array
    {
        $t = self::findByNumber($db, $eventId, $number);
        $ev = EventService::find($db, $eventId);
        $verdict = match (true) {
            $t['status'] === 'checked_in' => ['valid' => false, 'reason' => 'This ticket was already checked in at ' . $t['checked_in_at'] . '.'],
            $t['status'] === 'reserved' => ['valid' => false, 'reason' => 'This ticket is reserved but not paid/sold yet.'],
            $t['status'] === 'released' => ['valid' => false, 'reason' => 'This ticket was released or refunded and is no longer valid.'],
            $ev['status'] !== 'live' => ['valid' => false, 'reason' => 'Gates are closed: the concert is ' . $ev['status'] . '.'],
            default => ['valid' => true, 'reason' => 'Ticket is valid for entry.'],
        };
        return ['ticket' => $t] + $verdict;
    }

    /* ------------------------------------------------------------ commands */

    public static function reserve(PDO $db, array $actor, int $eventId, int $seatId, ?string $buyer): array
    {
        return self::tx($db, function () use ($db, $actor, $eventId, $seatId, $buyer) {
            $ev = self::openEvent($db, $eventId);
            $seat = self::seat($db, $seatId);
            $id = self::insertTicket($db, $eventId, $seat, 'reserved', $actor['id'], $buyer);
            $act = ActivityService::log($db, $actor['id'], $eventId, 'ticket:reserved', "{$actor['username']} reserved {$seat['seat_identifier']} ({$seat['short_name']}).", 'reserve');
            return [$id, $act, $ev];
        }, $eventId, 'Ticket reserved.');
    }

    /** Sells an available seat, or converts the reservation of that seat into a sale. */
    public static function sell(PDO $db, array $actor, int $eventId, int $seatId, ?string $buyer): array
    {
        return self::tx($db, function () use ($db, $actor, $eventId, $seatId, $buyer) {
            $ev = self::openEvent($db, $eventId);
            $seat = self::seat($db, $seatId);
            try {
                // Insert FIRST: the UNIQUE(event_id, active_seat_id) index is the arbiter. Locking a not-yet-existing
                // row with SELECT ... FOR UPDATE would take gap locks and deadlock concurrent sellers.
                $id = self::insertTicket($db, $eventId, $seat, 'sold', $actor['id'], $buyer);
            } catch (ApiException $e) {
                if ($e->errorCode !== 'seat_taken') { throw $e; }
                $cur = self::activeTicketForSeat($db, $eventId, $seatId, true);   // row exists now: plain record lock
                if ($cur === null || $cur['status'] !== 'reserved') {
                    throw new ApiException(409, 'This seat is no longer available.', [], 'seat_taken');
                }
                // price is re-read from the category at the moment of sale and frozen into price_at_sale
                $db->prepare("UPDATE tickets SET status='sold', price_at_sale=:p, sold_by=:u, sold_at=NOW(), buyer_name=COALESCE(:b, buyer_name) WHERE id=:id")
                   ->execute([':p' => $seat['price'], ':u' => $actor['id'], ':b' => $buyer, ':id' => $cur['id']]);
                $id = (int) $cur['id'];
            }
            $act = ActivityService::log($db, $actor['id'], $eventId, 'ticket:sold', "{$actor['username']} sold {$seat['seat_identifier']} ({$seat['short_name']}) for ₱" . number_format((float) $seat['price'], 2) . '.', 'sale');
            return [$id, $act, $ev];
        }, $eventId, 'Ticket sold.');
    }

    public static function release(PDO $db, array $actor, int $eventId, int $ticketId): array
    {
        return self::tx($db, function () use ($db, $actor, $eventId, $ticketId) {
            $ev = self::openEvent($db, $eventId);
            $t = self::lockTicket($db, $ticketId, $eventId);
            if ($t['status'] === 'sold' || $t['status'] === 'checked_in') {
                throw new ApiException(409, 'A sold ticket cannot simply be released. A manager must cancel (refund) it instead.');
            }
            if ($t['status'] !== 'reserved') {
                throw new ApiException(409, 'Only a reservation can be released (current status: ' . $t['status'] . ').');
            }
            $db->prepare("UPDATE tickets SET status='released', released_at=NOW() WHERE id=:id")->execute([':id' => $ticketId]);
            $act = ActivityService::log($db, $actor['id'], $eventId, 'ticket:released', "{$actor['username']} released the reservation of {$t['seat_identifier']}; the seat is available again.", 'release');
            return [$ticketId, $act, $ev];
        }, $eventId, 'Reservation released.');
    }

    public static function cancel(PDO $db, array $actor, int $eventId, int $ticketId): array
    {
        return self::tx($db, function () use ($db, $actor, $eventId, $ticketId) {
            $ev = self::openEvent($db, $eventId);
            $t = self::lockTicket($db, $ticketId, $eventId);
            if ($t['status'] === 'checked_in') {
                throw new ApiException(409, 'A checked-in ticket cannot be cancelled.');
            }
            if ($t['status'] !== 'sold') {
                throw new ApiException(409, 'Only a sold ticket can be cancelled (current status: ' . $t['status'] . ').');
            }
            $db->prepare("UPDATE tickets SET status='released', released_at=NOW() WHERE id=:id")->execute([':id' => $ticketId]);
            $act = ActivityService::log($db, $actor['id'], $eventId, 'ticket:cancelled', "{$actor['username']} cancelled sold ticket {$t['ticket_number']} ({$t['seat_identifier']}); ₱" . number_format((float) $t['price_at_sale'], 2) . ' removed from revenue.', 'cancel');
            return [$ticketId, $act, $ev];
        }, $eventId, 'Ticket cancelled.');
    }

    /** Accepts ticket_id or ticket_number. Requires a live concert and a sold ticket. */
    public static function checkIn(PDO $db, array $actor, int $eventId, ?int $ticketId, ?string $number): array
    {
        if ($ticketId === null && ($number === null || $number === '')) {
            throw new ApiException(422, 'Provide a ticket id or ticket number.', ['ticket_number' => 'This field is required.']);
        }
        return self::tx($db, function () use ($db, $actor, $eventId, $ticketId, $number) {
            $ev = EventService::lock($db, $eventId, true);
            if ($ev['status'] !== 'live') {
                throw new ApiException(409, 'Check-in is only available while the concert is live (current status: ' . $ev['status'] . ').');
            }
            if ($ticketId === null) {
                $st = $db->prepare('SELECT id FROM tickets WHERE event_id = :e AND ticket_number = :n');
                $st->execute([':e' => $eventId, ':n' => strtoupper(trim((string) $number))]);
                $ticketId = $st->fetchColumn();
                if ($ticketId === false) { throw new ApiException(404, 'No ticket with that number exists for this concert.'); }
                $ticketId = (int) $ticketId;
            }
            $t = self::lockTicket($db, $ticketId, $eventId);
            if ($t['status'] === 'checked_in') { throw new ApiException(409, 'This ticket was already checked in.'); }
            if ($t['status'] === 'reserved') { throw new ApiException(409, 'This ticket is reserved but not sold yet; it cannot enter.'); }
            if ($t['status'] !== 'sold') { throw new ApiException(409, 'This ticket is not valid for entry (status: ' . $t['status'] . ').'); }
            $db->prepare("UPDATE tickets SET status='checked_in', checked_in_at=NOW() WHERE id=:id")->execute([':id' => $ticketId]);
            $db->prepare('INSERT INTO attendance (ticket_id, checked_in_by) VALUES (:t, :u)')->execute([':t' => $ticketId, ':u' => $actor['id']]);
            $act = ActivityService::log($db, $actor['id'], $eventId, 'ticket:checked_in', "Gate confirmed {$t['seat_identifier']} ({$t['ticket_number']}).", 'checkin');
            return [$ticketId, $act, $ev];
        }, $eventId, 'Ticket checked in.');
    }

    /* ------------------------------------------------------------ internals */

    /** Runs $work in a transaction; after COMMIT, builds the response payload (ticket + fresh stats + activity). */
    private static function tx(PDO $db, callable $work, int $eventId, string $message): array
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            $db->beginTransaction();
            try {
                [$ticketId, $activity] = $work();
                $db->commit();
                break;
            } catch (Throwable $e) {
                if ($db->inTransaction()) { $db->rollBack(); }
                // 1213 = deadlock victim, 1205 = lock wait timeout: the whole transaction is safe to run again.
                $code = $e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0;
                if (in_array($code, [1213, 1205], true) && $attempt < 4) {
                    usleep(random_int(10, 60) * 1000);
                    continue;
                }
                throw $e;
            }
        }
        // Everything below is read-only and happens after the commit: a failure here cannot undo the sale.
        return ['ticket' => self::findById($db, $ticketId), 'activity' => $activity, 'stats' => DashboardService::statistics($db, $eventId), 'message' => $message];
    }

    private static function openEvent(PDO $db, int $eventId): array
    {
        $ev = EventService::lock($db, $eventId, true);
        if ($ev['is_archived'] || $ev['status'] === 'ended') {
            throw new ApiException(409, 'This concert has ended; ticket changes are closed.');
        }
        return $ev;
    }

    private static function seat(PDO $db, int $seatId): array
    {
        $st = $db->prepare('SELECT s.id, s.seat_identifier, c.price, c.short_name FROM seats s JOIN ticket_categories c ON c.id = s.category_id WHERE s.id = :id');
        $st->execute([':id' => $seatId]);
        $r = $st->fetch();
        if (!$r) { throw new ApiException(404, 'The selected seat does not exist.'); }
        return $r;
    }

    private static function activeTicketForSeat(PDO $db, int $eventId, int $seatId, bool $lock): ?array
    {
        $st = $db->prepare('SELECT id, status FROM tickets WHERE event_id = :e AND active_seat_id = :s' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([':e' => $eventId, ':s' => $seatId]);
        $r = $st->fetch();
        return $r ?: null;
    }

    private static function lockTicket(PDO $db, int $ticketId, int $eventId): array
    {
        $st = $db->prepare('SELECT t.id, t.status, t.ticket_number, t.price_at_sale, s.seat_identifier FROM tickets t JOIN seats s ON s.id = t.seat_id WHERE t.id = :id AND t.event_id = :e FOR UPDATE');
        $st->execute([':id' => $ticketId, ':e' => $eventId]);
        $r = $st->fetch();
        if (!$r) { throw new ApiException(404, 'Ticket not found for this concert.'); }
        return $r;
    }

    private static function insertTicket(PDO $db, int $eventId, array $seat, string $status, int $userId, ?string $buyer): int
    {
        $sql = 'INSERT INTO tickets (event_id, seat_id, ticket_number, status, price_at_sale, buyer_name, sold_by, sold_at)
                VALUES (:e, :s, :n, :st, :p, :b, :u, ' . ($status === 'sold' ? 'NOW()' : 'NULL') . ')';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = sprintf('TKT-%04d-%s', $eventId, strtoupper(bin2hex(random_bytes(4))));
            try {
                // A savepoint keeps the outer transaction usable after a duplicate-key error.
                $db->exec('SAVEPOINT ins');
                $db->prepare($sql)->execute([':e' => $eventId, ':s' => $seat['id'], ':n' => $number, ':st' => $status, ':p' => $seat['price'], ':b' => $buyer, ':u' => $userId]);
                return (int) $db->lastInsertId();
            } catch (PDOException $e) {
                $db->exec('ROLLBACK TO SAVEPOINT ins');
                if (($e->errorInfo[1] ?? 0) !== 1062) { throw $e; }
                if (str_contains($e->getMessage(), 'uq_ticket_number')) { continue; }   // number collision: retry
                throw new ApiException(409, 'This seat is no longer available.', [], 'seat_taken');
            }
        }
        throw new RuntimeException('Could not generate a unique ticket number.');
    }

    private static function cast(array $r): array
    {
        foreach (['id', 'event_id', 'seat_id', 'seat_row', 'seat_number'] as $k) { $r[$k] = (int) $r[$k]; }
        $r['price_at_sale'] = money($r['price_at_sale']);
        return $r;
    }
}
