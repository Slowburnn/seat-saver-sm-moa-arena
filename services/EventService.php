<?php
declare(strict_types=1);

/** Concert lifecycle: scheduled -> live -> ended (-> archived flag). Invalid transitions are rejected with 409. */
final class EventService
{
    private const SELECT = 'SELECT e.id, e.event_name, e.venue, e.event_date, e.start_time, e.status, e.is_archived, e.started_at, e.ended_at, e.created_at, u.username AS created_by_name,
        (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id AND t.status <> \'released\') AS ticket_count FROM events e LEFT JOIN staff_users u ON u.id = e.created_by';

    public static function list(PDO $db, array $f): array
    {
        $where = [];
        $a = [];
        $arch = $f['archived'] ?? '0';
        if ($arch !== 'all') { $where[] = 'e.is_archived = :arch'; $a[':arch'] = $arch === '1' ? 1 : 0; }
        if (!empty($f['status'])) { $where[] = 'e.status = :st'; $a[':st'] = $f['status']; }
        if (!empty($f['q'])) { $where[] = 'e.event_name LIKE :q'; $a[':q'] = '%' . addcslashes((string) $f['q'], '%_\\') . '%'; }
        if (!empty($f['from'])) { $where[] = 'e.event_date >= :from'; $a[':from'] = $f['from']; }
        if (!empty($f['to'])) { $where[] = 'e.event_date <= :to'; $a[':to'] = $f['to']; }
        $sql = self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY FIELD(e.status,'live','scheduled','ended'), e.event_date DESC, e.id DESC LIMIT 200";
        $st = $db->prepare($sql);
        $st->execute($a);
        return array_map([self::class, 'cast'], $st->fetchAll());
    }

    public static function find(PDO $db, int $id): array
    {
        $st = $db->prepare(self::SELECT . ' WHERE e.id = :id');
        $st->execute([':id' => $id]);
        $r = $st->fetch();
        if (!$r) {
            throw new ApiException(404, 'Concert not found.');
        }
        return self::cast($r);
    }

    /** The concert the dashboard should open by default: live > nearest scheduled > latest ended. */
    public static function defaultEventId(PDO $db): ?int
    {
        $sql = "SELECT id FROM events WHERE is_archived = 0 ORDER BY FIELD(status,'live','scheduled','ended'),
                CASE WHEN status='scheduled' THEN event_date END ASC, event_date DESC, id DESC LIMIT 1";
        $id = $db->query($sql)->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public static function create(PDO $db, array $actor, array $in): array
    {
        $name = v_string($in, 'event_name', 3, 150);
        $venue = v_string($in, 'venue', 2, 150, false) ?? 'SM MOA Arena';
        $date = v_date($in, 'event_date');
        $time = v_time($in, 'start_time');
        $db->prepare('INSERT INTO events (event_name, venue, event_date, start_time, created_by) VALUES (:n, :v, :d, :t, :u)')
           ->execute([':n' => $name, ':v' => $venue, ':d' => $date, ':t' => $time, ':u' => $actor['id']]);
        $id = (int) $db->lastInsertId();
        ActivityService::log($db, $actor['id'], $id, 'event:created', "{$actor['username']} created concert \"{$name}\" on {$date}.");
        return self::find($db, $id);
    }

    public static function update(PDO $db, array $actor, array $in): array
    {
        $id = v_int($in, 'id');
        $name = v_string($in, 'event_name', 3, 150);
        $venue = v_string($in, 'venue', 2, 150, false) ?? 'SM MOA Arena';
        $date = v_date($in, 'event_date');
        $time = v_time($in, 'start_time');
        $db->beginTransaction();
        try {
            $ev = self::lock($db, $id);
            if ($ev['status'] !== 'scheduled' || $ev['is_archived']) {
                throw new ApiException(409, 'Concert details can only be edited while the concert is scheduled.');
            }
            $db->prepare('UPDATE events SET event_name=:n, venue=:v, event_date=:d, start_time=:t WHERE id=:id')
               ->execute([':n' => $name, ':v' => $venue, ':d' => $date, ':t' => $time, ':id' => $id]);
            ActivityService::log($db, $actor['id'], $id, 'event:updated', "{$actor['username']} updated concert \"{$name}\" ({$date} {$time}).");
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        return self::find($db, $id);
    }

    public static function start(PDO $db, array $actor, int $id): array
    {
        $db->beginTransaction();
        try {
            $ev = self::lock($db, $id);
            if ($ev['is_archived'] || $ev['status'] !== 'scheduled') {
                throw new ApiException(409, "Only a scheduled concert can be started (current status: {$ev['status']}).");
            }
            $db->prepare("UPDATE events SET status='live', started_at=NOW() WHERE id=:id")->execute([':id' => $id]);
            ActivityService::log($db, $actor['id'], $id, 'event:started', "\"{$ev['event_name']}\" is now live. Gate check-in is open.", 'show');
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        return self::find($db, $id);
    }

    /** Ends a live concert. Unconfirmed reservations are released so they do not stay locked forever. */
    public static function end(PDO $db, array $actor, int $id): array
    {
        $db->beginTransaction();
        try {
            $ev = self::lock($db, $id);
            if ($ev['status'] !== 'live') {
                throw new ApiException(409, "Only a live concert can be ended (current status: {$ev['status']}).");
            }
            $rel = $db->prepare("UPDATE tickets SET status='released', released_at=NOW() WHERE event_id=:id AND status='reserved'");
            $rel->execute([':id' => $id]);
            $db->prepare("UPDATE events SET status='ended', ended_at=NOW() WHERE id=:id")->execute([':id' => $id]);
            $n = $rel->rowCount();
            ActivityService::log($db, $actor['id'], $id, 'event:ended', "\"{$ev['event_name']}\" has ended." . ($n ? " {$n} unpaid reservation(s) were released." : ''), 'show');
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        return self::find($db, $id);
    }

    public static function archive(PDO $db, array $actor, int $id): array
    {
        $db->beginTransaction();
        try {
            $ev = self::lock($db, $id);
            if ($ev['status'] !== 'ended') {
                throw new ApiException(409, 'Only ended concerts can be archived.');
            }
            if ($ev['is_archived']) {
                throw new ApiException(409, 'This concert is already archived.');
            }
            $db->prepare('UPDATE events SET is_archived = 1 WHERE id = :id')->execute([':id' => $id]);
            ActivityService::log($db, $actor['id'], $id, 'event:archived', "{$actor['username']} archived \"{$ev['event_name']}\". Sales history is preserved.");
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        return self::find($db, $id);
    }

    /** Hard delete is only allowed for a scheduled concert that never had any ticket row (history is never destroyed). */
    public static function delete(PDO $db, array $actor, int $id): array
    {
        $db->beginTransaction();
        try {
            $ev = self::lock($db, $id);
            $c = $db->prepare('SELECT COUNT(*) FROM tickets WHERE event_id = :id');
            $c->execute([':id' => $id]);
            if ($ev['status'] !== 'scheduled' || (int) $c->fetchColumn() > 0) {
                throw new ApiException(409, 'This concert has sales history or has started, so it cannot be deleted. Archive it after it ends instead.');
            }
            // Detach log rows (FK is SET NULL) then delete the event; keep an audit line with no event reference.
            $db->prepare('DELETE FROM events WHERE id = :id')->execute([':id' => $id]);
            ActivityService::log($db, $actor['id'], null, 'event:deleted', "{$actor['username']} deleted the unused concert \"{$ev['event_name']}\".", 'warn');
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
        return ['id' => $id, 'event_name' => $ev['event_name']];
    }

    /** Locks the event row; callers decide which statuses are acceptable. */
    public static function lock(PDO $db, int $id, bool $shared = false): array
    {
        // Shared lock: many sales may run together, but start/end/archive (exclusive) wait for them.
        $st = $db->prepare('SELECT * FROM events WHERE id = :id' . ($shared ? ' LOCK IN SHARE MODE' : ' FOR UPDATE'));
        $st->execute([':id' => $id]);
        $r = $st->fetch();
        if (!$r) {
            throw new ApiException(404, 'Concert not found.');
        }
        $r['is_archived'] = (bool) $r['is_archived'];
        return $r;
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['is_archived'] = (bool) $r['is_archived'];
        $r['ticket_count'] = (int) $r['ticket_count'];
        $r['start_time'] = substr((string) $r['start_time'], 0, 5);
        return $r;
    }
}
