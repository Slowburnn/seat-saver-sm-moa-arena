<?php
declare(strict_types=1);

final class StaffService
{
    private const COLS = 'id, username, full_name, role, status, created_at, updated_at, last_login_at';

    public static function list(PDO $db, ?string $q, ?string $role, ?string $status): array
    {
        $where = ['1=1'];
        $a = [];
        if ($q) { $where[] = '(username LIKE :q OR full_name LIKE :q)'; $a[':q'] = '%' . addcslashes($q, '%_\\') . '%'; }
        if ($role) { $where[] = 'role = :r'; $a[':r'] = $role; }
        if ($status) { $where[] = 'status = :s'; $a[':s'] = $status; }
        $st = $db->prepare('SELECT ' . self::COLS . ' FROM staff_users WHERE ' . implode(' AND ', $where) . ' ORDER BY status, role, username');
        $st->execute($a);
        return array_map([self::class, 'cast'], $st->fetchAll());
    }

    public static function find(PDO $db, int $id): array
    {
        $st = $db->prepare('SELECT ' . self::COLS . ' FROM staff_users WHERE id = :id');
        $st->execute([':id' => $id]);
        $r = $st->fetch();
        if (!$r) {
            throw new ApiException(404, 'Staff account not found.');
        }
        return self::cast($r);
    }

    public static function validatePassword(string $p): void
    {
        if (strlen($p) < 12) {
            throw new ApiException(422, 'Please correct the highlighted fields.', ['password' => 'Password must be at least 12 characters.']);
        }
    }

    public static function create(PDO $db, array $actor, array $in): array
    {
        $username = strtolower(v_string($in, 'username', 3, 60));
        if (!preg_match('/^[a-z0-9._-]+$/', $username)) {
            throw new ApiException(422, 'Please correct the highlighted fields.', ['username' => 'Use lowercase letters, numbers, dot, underscore or hyphen.']);
        }
        $full = v_string($in, 'full_name', 2, 150);
        $role = v_enum($in, 'role', array_keys(role_labels()));
        $password = (string) ($in['password'] ?? '');
        self::validatePassword($password);
        try {
            $db->prepare('INSERT INTO staff_users (username, password_hash, full_name, role) VALUES (:u, :h, :f, :r)')
               ->execute([':u' => $username, ':h' => password_hash($password, PASSWORD_DEFAULT), ':f' => $full, ':r' => $role]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new ApiException(409, 'That username is already taken.', ['username' => 'Already taken.']);
            }
            throw $e;
        }
        $id = (int) $db->lastInsertId();
        ActivityService::log($db, $actor['id'], null, 'staff:created', "{$actor['username']} created account {$username} ({$role}).");
        return self::find($db, $id);
    }

    public static function update(PDO $db, array $actor, array $in): array
    {
        $id = v_int($in, 'id');
        $full = v_string($in, 'full_name', 2, 150);
        $role = v_enum($in, 'role', array_keys(role_labels()));
        $db->beginTransaction();
        try {
            $cur = self::lockAccount($db, $id);
            if ($cur['role'] !== $role) {
                if ($id === $actor['id']) {
                    throw new ApiException(409, 'You cannot change your own role.');
                }
                if ($cur['role'] === ROLE_ADMIN) {
                    self::assertAnotherActiveAdmin($db, $id);
                }
            }
            $db->prepare('UPDATE staff_users SET full_name = :f, role = :r WHERE id = :id')->execute([':f' => $full, ':r' => $role, ':id' => $id]);
            ActivityService::log($db, $actor['id'], null, 'staff:updated', "{$actor['username']} updated account {$cur['username']} (role: {$role}).");
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return self::find($db, $id);
    }

    public static function setStatus(PDO $db, array $actor, int $id, string $status): array
    {
        $db->beginTransaction();
        try {
            $cur = self::lockAccount($db, $id);
            if ($cur['status'] === $status) {
                throw new ApiException(409, "Account is already {$status}.");
            }
            if ($status === 'inactive') {
                if ($id === $actor['id']) {
                    throw new ApiException(409, 'You cannot deactivate your own account.');
                }
                if ($cur['role'] === ROLE_ADMIN) {
                    self::assertAnotherActiveAdmin($db, $id);
                }
            }
            $db->prepare('UPDATE staff_users SET status = :s WHERE id = :id')->execute([':s' => $status, ':id' => $id]);
            ActivityService::log($db, $actor['id'], null, 'staff:status', "{$actor['username']} set {$cur['username']} to {$status}.", $status === 'inactive' ? 'warn' : 'info');
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return self::find($db, $id);
    }

    public static function resetPassword(PDO $db, array $actor, int $id, string $password): void
    {
        self::validatePassword($password);
        $cur = self::find($db, $id);
        $db->prepare('UPDATE staff_users SET password_hash = :h WHERE id = :id')->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $id]);
        ActivityService::log($db, $actor['id'], null, 'staff:password', "{$actor['username']} reset the password of {$cur['username']}.", 'warn');
    }

    private static function lockAccount(PDO $db, int $id): array
    {
        $st = $db->prepare('SELECT id, username, role, status FROM staff_users WHERE id = :id FOR UPDATE');
        $st->execute([':id' => $id]);
        $r = $st->fetch();
        if (!$r) {
            throw new ApiException(404, 'Staff account not found.');
        }
        return $r;
    }

    private static function assertAnotherActiveAdmin(PDO $db, int $excludeId): void
    {
        $st = $db->prepare("SELECT COUNT(*) FROM staff_users WHERE role = 'administrator' AND status = 'active' AND id <> :id FOR UPDATE");
        $st->execute([':id' => $excludeId]);
        if ((int) $st->fetchColumn() < 1) {
            throw new ApiException(409, 'At least one active administrator must remain.');
        }
    }

    private static function cast(array $r): array
    {
        $r['id'] = (int) $r['id'];
        return $r;
    }
}
