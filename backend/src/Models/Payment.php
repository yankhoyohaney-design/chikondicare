<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Payments for completed consultations (FR-PAY-001..009, FR-SRCH-006, 009).
 */
final class Payment extends Model
{
    private const SELECT = "SELECT pay.*, pm.name AS method_name,
                                   c.diagnosis, c.created_at AS consulted_at,
                                   a.appointment_date, a.start_time, a.patient_id,
                                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.patient_number, p.phone AS patient_phone,
                                   CONCAT('Dr ', ds.first_name, ' ', ds.last_name) AS doctor_name,
                                   CONCAT(rs.first_name, ' ', rs.last_name) AS recorded_by_name
                              FROM payments pay
                              JOIN payment_methods pm ON pm.id = pay.payment_method_id
                              JOIN consultations c    ON c.id = pay.consultation_id
                              JOIN appointments a     ON a.id = c.appointment_id
                              JOIN patients p         ON p.id = a.patient_id
                              JOIN doctors d          ON d.id = a.doctor_id
                              JOIN staff ds           ON ds.id = d.staff_id
                              JOIN staff rs           ON rs.id = pay.recorded_by";

    public static function find(int $id): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE pay.id = ?', [$id]);
    }

    public static function methods(): array
    {
        return self::db()->fetchAll('SELECT * FROM payment_methods ORDER BY id');
    }

    /**
     * FR-PAY-003..007: record a payment and give it a unique receipt number
     * (RCT-YYYYMMDD-000042, built from the auto-increment id). Returns the id,
     * or null if this consultation was already paid (UNIQUE consultation_id).
     */
    public static function record(int $consultationId, float $amount, int $methodId, int $staffId): ?int
    {
        try {
            return self::db()->transaction(function ($db) use ($consultationId, $amount, $methodId, $staffId): int {
                $id = $db->insert(
                    'INSERT INTO payments (consultation_id, amount, payment_method_id, recorded_by) VALUES (?, ?, ?, ?)',
                    [$consultationId, number_format($amount, 2, '.', ''), $methodId, $staffId]
                );
                $db->execute(
                    'UPDATE payments SET receipt_number = ? WHERE id = ?',
                    [sprintf('RCT-%s-%06d', date('Ymd'), $id), $id]
                );
                return $id;
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return null;
            }
            throw $e;
        }
    }

    public static function search(array $f, int $limit, int $offset): array
    {
        [$where, $params] = self::where($f);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(self::SELECT . " $where ORDER BY pay.paid_at DESC, pay.id DESC LIMIT :limit OFFSET :offset", $params);
    }

    /** [count, total amount] for the current filters. */
    public static function totals(array $f): array
    {
        [$where, $params] = self::where($f);
        $row = self::db()->fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(pay.amount), 0) AS total
               FROM payments pay
               JOIN consultations c ON c.id = pay.consultation_id
               JOIN appointments a  ON a.id = c.appointment_id
               JOIN patients p      ON p.id = a.patient_id
              $where",
            $params
        );
        return [(int) $row['n'], (float) $row['total']];
    }

    private static function where(array $f): array
    {
        $clauses = [];
        $params  = [];
        if (!empty($f['q'])) {
            $clauses[] = "(pay.receipt_number = :q_rct OR p.patient_number = :q_num OR CONCAT(p.first_name, ' ', p.last_name) LIKE :q_name)";
            $params['q_rct']  = strtoupper($f['q']);
            $params['q_num']  = strtoupper($f['q']);
            $params['q_name'] = '%' . $f['q'] . '%';
        }
        if (!empty($f['date_from'])) {
            $clauses[] = 'pay.paid_at >= :df';
            $params['df'] = $f['date_from'] . ' 00:00:00';
        }
        if (!empty($f['date_to'])) {
            $clauses[] = 'pay.paid_at <= :dt';
            $params['dt'] = $f['date_to'] . ' 23:59:59';
        }
        if (!empty($f['method_id'])) {
            $clauses[] = 'pay.payment_method_id = :m';
            $params['m'] = (int) $f['method_id'];
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }
}
