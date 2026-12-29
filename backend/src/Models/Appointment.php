<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Appointments (FR-APP-008..014, FR-SRCH-002..005, 008).
 */
final class Appointment extends Model
{
    public const BOOKED     = 'booked';
    public const CHECKED_IN = 'checked_in';
    public const COMPLETED  = 'completed';
    public const CANCELLED  = 'cancelled';

    public const STATUSES = [
        self::BOOKED     => 'Booked',
        self::CHECKED_IN => 'Checked in',
        self::COMPLETED  => 'Completed',
        self::CANCELLED  => 'Cancelled',
    ];

    private const SELECT = "SELECT a.*,
                                   p.patient_number, p.first_name AS patient_first_name, p.last_name AS patient_last_name,
                                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                                   p.date_of_birth, p.gender, p.phone AS patient_phone,
                                   d.doctor_number, d.consulting_room, d.employment_type,
                                   CONCAT('Dr ', ds.first_name, ' ', ds.last_name) AS doctor_name,
                                   CONCAT(bs.first_name, ' ', bs.last_name) AS booked_by_name,
                                   c.cancelled_at, c.reason AS cancel_reason,
                                   CONCAT(ck.first_name, ' ', ck.last_name) AS checked_in_by_name,
                                   CONCAT(cs.first_name, ' ', cs.last_name) AS cancelled_by_name
                              FROM appointments a
                              JOIN patients p  ON p.id  = a.patient_id
                              JOIN doctors d   ON d.id  = a.doctor_id
                              JOIN staff ds    ON ds.id = d.staff_id
                              JOIN staff bs    ON bs.id = a.booked_by
                              LEFT JOIN cancellations c ON c.appointment_id = a.id
                              LEFT JOIN staff cs ON cs.id = c.cancelled_by
                              LEFT JOIN staff ck ON ck.id = a.checked_in_by";

    public static function find(int $id): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE a.id = ?', [$id]);
    }

    /**
     * Start times already taken (not cancelled) for a doctor on a date, as 'HH:MM'.
     * $ignoreId: leave one appointment out (the one being rescheduled).
     */
    public static function takenTimes(int $doctorId, string $date, ?int $ignoreId = null): array
    {
        $rows = self::db()->fetchAll(
            "SELECT TIME_FORMAT(start_time, '%H:%i') AS t
               FROM appointments
              WHERE doctor_id = ? AND appointment_date = ? AND status <> 'cancelled' AND id <> ?",
            [$doctorId, $date, $ignoreId ?? 0]
        );
        return array_column($rows, 't');
    }

    /** Does the patient already hold a live appointment at this date/time (with any doctor)? */
    public static function patientHasClash(int $patientId, string $date, string $time, ?int $ignoreId = null): bool
    {
        return (int) self::db()->fetchValue(
            "SELECT COUNT(*) FROM appointments
              WHERE patient_id = ? AND appointment_date = ? AND start_time = ? AND status <> 'cancelled' AND id <> ?",
            [$patientId, $date, $time, $ignoreId ?? 0]
        ) > 0;
    }

    /** Does the patient already have a live appointment with this doctor on this day? */
    public static function patientHasDoctorSameDay(int $patientId, int $doctorId, string $date, ?int $ignoreId = null): bool
    {
        return (int) self::db()->fetchValue(
            "SELECT COUNT(*) FROM appointments
              WHERE patient_id = ? AND doctor_id = ? AND appointment_date = ? AND status <> 'cancelled' AND id <> ?",
            [$patientId, $doctorId, $date, $ignoreId ?? 0]
        ) > 0;
    }

    /** Patient's upcoming live appointments (shown when booking, to avoid duplicates). */
    public static function upcomingForPatient(int $patientId): array
    {
        return self::db()->fetchAll(
            self::SELECT . " WHERE a.patient_id = ? AND a.appointment_date >= CURDATE() AND a.status = 'booked'
                             ORDER BY a.appointment_date, a.start_time",
            [$patientId]
        );
    }

    /**
     * Create a booking. The UNIQUE key uq_doctor_slot makes the database
     * reject a double booking even if two receptionists click at the same moment.
     * Returns the new id, or null if the slot was taken.
     */
    public static function create(int $patientId, int $doctorId, string $date, string $time, int $bookedBy): ?int
    {
        try {
            return self::db()->insert(
                'INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, booked_by)
                 VALUES (?, ?, ?, ?, ?)',
                [$patientId, $doctorId, $date, $time, $bookedBy]
            );
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {   // duplicate key -> slot taken
                return null;
            }
            throw $e;
        }
    }

    /**
     * Move a booked appointment to a new slot. The old one is cancelled (reason
     * records where it moved to) and the new one booked in ONE transaction:
     * if the new slot is taken meanwhile, nothing changes and null is returned.
     */
    public static function reschedule(int $oldId, int $doctorId, string $date, string $time, int $staffId): ?int
    {
        $db = self::db();
        try {
            return $db->transaction(function ($db) use ($oldId, $doctorId, $date, $time, $staffId): int {
                $old = $db->fetch("SELECT * FROM appointments WHERE id = ? AND status = 'booked' FOR UPDATE", [$oldId]);
                if (!$old) {
                    throw new \RuntimeException('not-booked');
                }
                $db->execute("UPDATE appointments SET status = 'cancelled' WHERE id = ?", [$oldId]);
                $db->insert(
                    'INSERT INTO cancellations (appointment_id, reason, cancelled_by) VALUES (?, ?, ?)',
                    [$oldId, 'Rescheduled to ' . date('D j M Y', strtotime($date)) . ' at ' . $time, $staffId]
                );
                return $db->insert(
                    'INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, booked_by) VALUES (?, ?, ?, ?, ?)',
                    [(int) $old['patient_id'], $doctorId, $date, $time, $staffId]
                );
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return null;   // slot taken -> transaction rolled back, old booking intact
            }
            throw $e;
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'not-booked') {
                return null;
            }
            throw $e;
        }
    }

    /**
     * FR-APP-011..014: cancel, recording date + reason. Only 'booked'
     * appointments can be cancelled. Returns false if it was not cancellable.
     */
    public static function cancel(int $id, string $reason, int $staffId): bool
    {
        return self::db()->transaction(function ($db) use ($id, $reason, $staffId): bool {
            $changed = $db->execute(
                "UPDATE appointments SET status = 'cancelled' WHERE id = ? AND status = 'booked'",
                [$id]
            );
            if ($changed !== 1) {
                return false;
            }
            $db->insert(
                'INSERT INTO cancellations (appointment_id, reason, cancelled_by) VALUES (?, ?, ?)',
                [$id, $reason, $staffId]
            );
            return true;
        });
    }

    // ------------------------------------------------------------------
    // Patient history + check-in (FR-CHK-001..008)
    // ------------------------------------------------------------------

    /** All appointments of one patient, newest first. */
    public static function forPatient(int $patientId, int $limit = 50): array
    {
        return self::db()->fetchAll(
            self::SELECT . ' WHERE a.patient_id = :p ORDER BY a.appointment_date DESC, a.start_time DESC LIMIT :limit',
            ['p' => $patientId, 'limit' => $limit]
        );
    }

    /** FR-CHK-001 / 002: today's appointments, optionally for one patient number. */
    public static function today(?string $patientNumber = null, ?string $status = null): array
    {
        $sql    = self::SELECT . ' WHERE a.appointment_date = CURDATE()';
        $params = [];
        if ($patientNumber) {
            $sql .= ' AND p.patient_number = :num';
            $params['num'] = strtoupper($patientNumber);
        }
        if ($status) {
            $sql .= ' AND a.status = :status';
            $params['status'] = $status;
        }
        return self::db()->fetchAll($sql . ' ORDER BY a.start_time, ds.last_name', $params);
    }

    /**
     * FR-CHK-004..008: mark as checked in. Only a BOOKED appointment for TODAY
     * can be checked in - cancelled, already checked-in, completed, past or
     * future appointments are refused. Returns an error message, or null on success.
     */
    public static function checkIn(int $id, int $staffId): ?string
    {
        $appt = self::find($id);
        if (!$appt) {
            return 'No such appointment exists.';                               // FR-CHK-007
        }
        if ($appt['status'] === self::CANCELLED) {
            return 'This appointment was cancelled and cannot be checked in.';  // FR-CHK-006
        }
        if ($appt['status'] !== self::BOOKED) {
            return 'This patient is already ' . strtolower(self::STATUSES[$appt['status']]) . '.';
        }
        if ($appt['appointment_date'] !== date('Y-m-d')) {
            return 'This appointment is for ' . date('D j M Y', strtotime($appt['appointment_date'])) . ', not today.';
        }
        $changed = self::db()->execute(
            "UPDATE appointments SET status = 'checked_in', checked_in_at = NOW(), checked_in_by = ?
              WHERE id = ? AND status = 'booked' AND appointment_date = CURDATE()",
            [$staffId, $id]
        );
        return $changed === 1 ? null : 'The appointment changed while you were working. Please refresh.';
    }

    /** Doctor calls a checked-in patient in (shown + announced on the waiting-room display). */
    public static function call(int $id, int $doctorId): bool
    {
        return self::db()->execute(
            "UPDATE appointments SET called_at = NOW()
              WHERE id = ? AND doctor_id = ? AND status = 'checked_in' AND appointment_date = CURDATE()",
            [$id, $doctorId]
        ) === 1;
    }

    /** Call automatically when the doctor opens the consultation, unless already called. */
    public static function callIfNotCalled(int $id): void
    {
        self::db()->execute(
            "UPDATE appointments SET called_at = NOW() WHERE id = ? AND status = 'checked_in' AND called_at IS NULL",
            [$id]
        );
    }

    /** FR-CON-001: today's appointments for a doctor that are waiting or done. */
    public static function doctorToday(int $doctorId): array
    {
        return self::db()->fetchAll(
            self::SELECT . " WHERE a.doctor_id = ? AND a.appointment_date = CURDATE()
                             AND a.status IN ('checked_in', 'completed')
                             ORDER BY FIELD(a.status, 'checked_in', 'completed'), a.checked_in_at",
            [$doctorId]
        );
    }

    // ------------------------------------------------------------------
    // Search / filter / paginate (FR-SRCH-002..005, 008)
    // ------------------------------------------------------------------

    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::where($filters);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(
            self::SELECT . " $where ORDER BY a.appointment_date DESC, a.start_time ASC LIMIT :limit OFFSET :offset",
            $params
        );
    }

    public static function count(array $filters): int
    {
        [$where, $params] = self::where($filters);
        return (int) self::db()->fetchValue(
            "SELECT COUNT(*) FROM appointments a JOIN patients p ON p.id = a.patient_id $where",
            $params
        );
    }

    /** Daily list for one doctor (report), ordered by time. */
    public static function dailyForDoctor(int $doctorId, string $date): array
    {
        return self::db()->fetchAll(
            self::SELECT . ' WHERE a.doctor_id = ? AND a.appointment_date = ? ORDER BY a.start_time',
            [$doctorId, $date]
        );
    }

    private static function where(array $f): array
    {
        $clauses = [];
        $params  = [];

        if (!empty($f['q'])) {
            $clauses[] = "(p.patient_number = :q_exact OR CONCAT(p.first_name, ' ', p.last_name) LIKE :q_like)";
            $params['q_exact'] = strtoupper($f['q']);
            $params['q_like']  = '%' . $f['q'] . '%';
        }
        if (!empty($f['date_from'])) {
            $clauses[] = 'a.appointment_date >= :date_from';
            $params['date_from'] = $f['date_from'];
        }
        if (!empty($f['date_to'])) {
            $clauses[] = 'a.appointment_date <= :date_to';
            $params['date_to'] = $f['date_to'];
        }
        if (!empty($f['doctor_id'])) {
            $clauses[] = 'a.doctor_id = :doctor_id';
            $params['doctor_id'] = (int) $f['doctor_id'];
        }
        if (!empty($f['status'])) {
            $clauses[] = 'a.status = :status';
            $params['status'] = $f['status'];
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }
}
