<?php
declare(strict_types=1);

/** Persistent activity records. Called inside the same DB transaction as the operation it records. */
final class ActivityService
{
    public static function log(PDO $db, ?int $userId, ?int $eventId, string $action, string $description, string $tone = 'info'): array
    {
        $st = $db->prepare('INSERT INTO activity_logs (user_id, event_id, action, tone, description) VALUES (:u, :e, :a, :t, :d)');
        $st->execute([':u' => $userId, ':e' => $eventId, ':a' => $action, ':t' => $tone, ':d' => mb_substr($description, 0, 500)]);
        return self::find($db, (int) $db->lastInsertId());
    }

    public static function find(PDO $db, int $id): array
    {
        $st = $db->prepare(self::baseSql() . ' WHERE a.id = :id');
        $st->execute([':id' => $id]);
        return self::cast($st->fetch());
    }

    public static function recent(PDO $db, ?int $eventId, int $limit = 20, int $afterId = 0, ?string $action = null, int $offset = 0): array
    {
        $where = ['a.id > :after'];
        $args = [':after' => $afterId];
        if ($eventId !== null) {
            $where[] = 'a.event_id = :e';
            $args[':e'] = $eventId;
        }
        if ($action !== null && $action !== '') {
            $where[] = 'a.action = :act';
            $args[':act'] = $action;
        }
        $sql = self::baseSql() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $st = $db->prepare($sql);
        $st->execute($args);
        return array_map([self::class, 'cast'], $st->fetchAll());
    }

    private static function baseSql(): string
    {
        return 'SELECT a.id, a.user_id, a.event_id, a.action, a.tone, a.description, a.created_at, u.username
                FROM activity_logs a LEFT JOIN staff_users u ON u.id = a.user_id';
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['user_id'] = $r['user_id'] !== null ? (int) $r['user_id'] : null;
        $r['event_id'] = $r['event_id'] !== null ? (int) $r['event_id'] : null;
        return $r;
    }
}
