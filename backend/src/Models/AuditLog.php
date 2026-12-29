<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * FR-ADM-015: audit trail of staff logins and logouts, and of access to patient records.
 */
final class AuditLog extends Model
{
    public const LOGIN           = 'login';
    public const LOGOUT          = 'logout';
    public const LOGIN_FAILED    = 'login_failed';
    public const SESSION_TIMEOUT = 'session_timeout';
    public const ACCOUNT_LOCKED   = 'account_locked';
    public const ACCOUNT_UNLOCKED = 'account_unlocked';
    public const PATIENT_VIEWED   = 'patient_viewed';
    public const RECORD_VIEWED    = 'record_viewed';

    /** code => [label, badge colour] - one place for every screen that shows the log */
    public const LABELS = [
        'login'            => ['Login', 'success'],
        'logout'           => ['Logout', 'secondary'],
        'login_failed'     => ['Failed login', 'danger'],
        'session_timeout'  => ['Session timeout', 'warning'],
        'account_locked'   => ['Account locked', 'danger'],
        'account_unlocked' => ['Account unlocked', 'info'],
        'patient_viewed'   => ['Patient record viewed', 'info'],
        'record_viewed'    => ['Prescriptions viewed', 'info'],
    ];

    public static function record(string $action, ?int $staffId, string $username, ?int $patientId = null): void
    {
        self::db()->insert(
            'INSERT INTO audit_logs (staff_id, username_attempted, action, patient_id, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $staffId,
                mb_substr($username, 0, 50),
                $action,
                $patientId,
                $_SERVER['REMOTE_ADDR'] ?? null,
                isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]
        );
    }

    /** Filtered list for the admin audit-log page. */
    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::where($filters);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(
            "SELECT a.*, CONCAT(s.first_name, ' ', s.last_name) AS staff_name
               FROM audit_logs a
               LEFT JOIN staff s ON s.id = a.staff_id
              $where
              ORDER BY a.created_at DESC, a.id DESC
              LIMIT :limit OFFSET :offset",
            $params
        );
    }

    public static function count(array $filters): int
    {
        [$where, $params] = self::where($filters);
        return (int) self::db()->fetchValue("SELECT COUNT(*) FROM audit_logs a $where", $params);
    }

    private static function where(array $f): array
    {
        $clauses = [];
        $params  = [];
        if (!empty($f['sign_ins_only'])) {
            $clauses[] = "a.action NOT IN ('patient_viewed','record_viewed')";
        }
        if (!empty($f['username'])) {
            $clauses[] = 'a.username_attempted LIKE :username';
            $params['username'] = '%' . $f['username'] . '%';
        }
        if (!empty($f['action'])) {
            $clauses[] = 'a.action = :action';
            $params['action'] = $f['action'];
        }
        if (!empty($f['date_from'])) {
            $clauses[] = 'a.created_at >= :date_from';
            $params['date_from'] = $f['date_from'] . ' 00:00:00';
        }
        if (!empty($f['date_to'])) {
            $clauses[] = 'a.created_at <= :date_to';
            $params['date_to'] = $f['date_to'] . ' 23:59:59';
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }
}
