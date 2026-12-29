<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Staff accounts (FR-ADM-001..005) and the lookups used by Auth.
 */
final class Staff extends Model
{
    private const SELECT = "SELECT s.id, s.username, s.first_name, s.last_name, s.email, s.phone, s.role_id,
                                   s.is_active, s.must_change_password, s.last_login_at, s.created_at,
                                   s.failed_logins, s.locked_until,
                                   CONCAT(s.first_name, ' ', s.last_name) AS full_name,
                                   r.code AS role_code, r.name AS role_name, d.id AS doctor_id
                              FROM staff s
                              JOIN roles r ON r.id = s.role_id
                              LEFT JOIN doctors d ON d.staff_id = s.id";

    // ---- Used by Auth -----------------------------------------------------

    public static function findByUsername(string $username): ?array
    {
        return self::db()->fetch(
            'SELECT id, username, password_hash, is_active, failed_logins, locked_until FROM staff WHERE username = ?',
            [$username]
        );
    }

    /** Staff row joined with role and (if an active doctor) the doctor id. No password hash. */
    public static function findWithRole(int $id): ?array
    {
        return self::db()->fetch(
            'SELECT s.id, s.username, s.first_name, s.last_name, s.email, s.phone,
                    s.is_active, s.must_change_password, s.last_login_at, s.ui_theme,
                    r.code AS role_code, r.name AS role_name,
                    d.id AS doctor_id
               FROM staff s
               JOIN roles r        ON r.id = s.role_id
               LEFT JOIN doctors d ON d.staff_id = s.id AND d.is_active = 1
              WHERE s.id = ?',
            [$id]
        );
    }

    public static function passwordHash(int $id): ?string
    {
        return self::db()->fetchValue('SELECT password_hash FROM staff WHERE id = ?', [$id]);
    }

    /** $mustChange = true when an admin sets/resets it (FR-AUTH-005). */
    public static function updatePassword(int $id, string $plain, bool $mustChange): void
    {
        self::db()->execute(
            'UPDATE staff SET password_hash = ?, must_change_password = ? WHERE id = ?',
            [password_hash($plain, PASSWORD_DEFAULT), $mustChange ? 1 : 0, $id]
        );
    }

    /**
     * Count a wrong password. When the count reaches $max the account is locked
     * for $minutes and the counter starts again. Returns true if it just locked.
     */
    public static function registerFailedLogin(int $id, int $max, int $minutes): bool
    {
        self::db()->execute('UPDATE staff SET failed_logins = failed_logins + 1 WHERE id = ?', [$id]);
        $locked = self::db()->execute(
            'UPDATE staff SET locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE), failed_logins = 0
              WHERE id = ? AND failed_logins >= ?',
            [$minutes, $id, $max]
        );
        return $locked === 1;
    }

    /** Successful login, admin unlock or password reset clears the lock. */
    public static function clearLock(int $id): void
    {
        self::db()->execute('UPDATE staff SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$id]);
    }

    public static function isLocked(?string $lockedUntil): bool
    {
        return $lockedUntil !== null && strtotime($lockedUntil) > time();
    }

    /** Light / dark / system theme, remembered per account. */
    public static function setTheme(int $id, string $theme): void
    {
        if (in_array($theme, ['system', 'light', 'dark'], true)) {
            self::db()->execute('UPDATE staff SET ui_theme = ? WHERE id = ?', [$theme, $id]);
        }
    }

    public static function touchLastLogin(int $id): void
    {
        self::db()->execute('UPDATE staff SET last_login_at = NOW() WHERE id = ?', [$id]);
    }

    // ---- Administration ---------------------------------------------------

    public static function find(int $id): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE s.id = ?', [$id]);
    }

    public static function roles(bool $includeDoctor = true): array
    {
        return self::db()->fetchAll(
            'SELECT * FROM roles' . ($includeDoctor ? '' : " WHERE code <> 'doctor'") . ' ORDER BY id'
        );
    }

    public static function search(array $f, int $limit, int $offset): array
    {
        [$where, $params] = self::where($f);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(self::SELECT . " $where ORDER BY s.is_active DESC, s.last_name, s.first_name LIMIT :limit OFFSET :offset", $params);
    }

    public static function count(array $f): int
    {
        [$where, $params] = self::where($f);
        return (int) self::db()->fetchValue("SELECT COUNT(*) FROM staff s JOIN roles r ON r.id = s.role_id $where", $params);
    }

    private static function where(array $f): array
    {
        $c = [];
        $p = [];
        if (!empty($f['q'])) {
            $c[] = "(s.username LIKE :q1 OR CONCAT(s.first_name, ' ', s.last_name) LIKE :q2 OR s.email LIKE :q3)";
            $p['q1'] = $p['q2'] = $p['q3'] = '%' . $f['q'] . '%';
        }
        if (!empty($f['role'])) {
            $c[] = 'r.code = :role';
            $p['role'] = $f['role'];
        }
        if (($f['status'] ?? '') === 'active') {
            $c[] = 's.is_active = 1';
        } elseif (($f['status'] ?? '') === 'inactive') {
            $c[] = 's.is_active = 0';
        }
        return [$c ? 'WHERE ' . implode(' AND ', $c) : '', $p];
    }

    /** FR-ADM-001: create with a temporary password the user must change on first login. */
    public static function create(array $d, string $tempPassword): int
    {
        return self::db()->insert(
            'INSERT INTO staff (username, password_hash, first_name, last_name, email, phone, role_id, must_change_password)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
            [$d['username'], password_hash($tempPassword, PASSWORD_DEFAULT), $d['first_name'], $d['last_name'],
             $d['email'], $d['phone'], (int) $d['role_id']]
        );
    }

    /** FR-ADM-003 / 005 */
    public static function update(int $id, array $d): void
    {
        self::db()->execute(
            'UPDATE staff SET first_name = ?, last_name = ?, email = ?, phone = ?, role_id = ? WHERE id = ?',
            [$d['first_name'], $d['last_name'], $d['email'], $d['phone'], (int) $d['role_id'], $id]
        );
    }

    /** FR-ADM-004: deactivating is the normal way to remove access (history is kept). */
    public static function setActive(int $id, bool $active): void
    {
        self::db()->execute('UPDATE staff SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
    }

    /**
     * Has this account done anything the records point to? If so it must be
     * deactivated, not deleted (otherwise history would lose who did what).
     */
    public static function hasActivity(int $id): bool
    {
        $sql = 'SELECT (SELECT COUNT(*) FROM appointments WHERE booked_by = :a OR checked_in_by = :b)
                     + (SELECT COUNT(*) FROM cancellations WHERE cancelled_by = :c)
                     + (SELECT COUNT(*) FROM patients WHERE registered_by = :d)
                     + (SELECT COUNT(*) FROM payments WHERE recorded_by = :e)
                     + (SELECT COUNT(*) FROM fee_settings WHERE created_by = :f)
                     + (SELECT COUNT(*) FROM doctors WHERE staff_id = :g)';
        return (int) self::db()->fetchValue($sql, ['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id, 'e' => $id, 'f' => $id, 'g' => $id]) > 0;
    }

    public static function delete(int $id): void
    {
        self::db()->execute('DELETE FROM staff WHERE id = ?', [$id]);
    }

    public static function roleId(string $code): int
    {
        return (int) self::db()->fetchValue('SELECT id FROM roles WHERE code = ?', [$code]);
    }

    /** Readable temporary password, e.g. "Cc7k3m9Q2". Meets the password rules. */
    public static function temporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $s = '';
        for ($i = 0; $i < 6; $i++) {
            $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return 'Cc' . $s . random_int(2, 9) . chr(random_int(65, 90));
    }
}
