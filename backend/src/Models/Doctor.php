<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Doctors (FR-ADM-006..011). A doctor is a staff member (name, phone, login)
 * plus doctor-specific data; visiting doctors also have a visiting_doctors row.
 */
final class Doctor extends Model
{
    private const SELECT = "SELECT d.id, d.staff_id, d.doctor_number, d.consulting_room, d.employment_type, d.is_active,
                                   s.first_name, s.last_name, s.phone, s.email, s.username, s.is_active AS staff_active, s.locked_until,
                                   CONCAT('Dr ', s.first_name, ' ', s.last_name) AS name,
                                   v.next_visit_date, v.next_visit_start, v.next_visit_duration_mins
                              FROM doctors d
                              JOIN staff s ON s.id = d.staff_id
                              LEFT JOIN visiting_doctors v ON v.doctor_id = d.id";

    public static function find(int $id): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE d.id = ?', [$id]);
    }

    /** Active doctors whose staff account is also active. */
    public static function allActive(): array
    {
        return self::db()->fetchAll(self::SELECT . ' WHERE d.is_active = 1 AND s.is_active = 1 ORDER BY s.last_name, s.first_name');
    }

    /** Active visiting doctors, soonest visit first; past or missing dates go last. */
    public static function visitingSchedule(): array
    {
        return self::db()->fetchAll(
            self::SELECT . " WHERE d.employment_type = 'visiting' AND d.is_active = 1 AND s.is_active = 1
              ORDER BY COALESCE(v.next_visit_date < ?, 1), v.next_visit_date, v.next_visit_start, s.last_name",
            [date('Y-m-d')]
        );
    }

    /** Is the doctor marked away (leave, training...) on this date? Returns the reason or null. */
    public static function unavailabilityOn(int $doctorId, string $date): ?string
    {
        $row = self::db()->fetch(
            "SELECT COALESCE(reason, 'Not available') AS reason
               FROM doctor_unavailability
              WHERE doctor_id = ? AND ? BETWEEN date_from AND date_to
              LIMIT 1",
            [$doctorId, $date]
        );
        return $row['reason'] ?? null;
    }

    // ---- Administration ---------------------------------------------------

    public static function search(array $f, int $limit, int $offset): array
    {
        [$where, $params] = self::where($f);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(
            "SELECT x.*, (SELECT COUNT(*) FROM patients p WHERE p.registered_doctor_id = x.id) AS patient_count
               FROM (" . self::SELECT . " $where) x
              ORDER BY x.is_active DESC, x.last_name, x.first_name LIMIT :limit OFFSET :offset",
            $params
        );
    }

    public static function count(array $f): int
    {
        [$where, $params] = self::where($f);
        return (int) self::db()->fetchValue("SELECT COUNT(*) FROM doctors d JOIN staff s ON s.id = d.staff_id $where", $params);
    }

    private static function where(array $f): array
    {
        $c = [];
        $p = [];
        if (!empty($f['q'])) {
            $c[] = "(CONCAT(s.first_name, ' ', s.last_name) LIKE :q1 OR d.doctor_number LIKE :q2)";
            $p['q1'] = $p['q2'] = '%' . $f['q'] . '%';
        }
        if (!empty($f['type'])) {
            $c[] = 'd.employment_type = :type';
            $p['type'] = $f['type'];
        }
        if (($f['status'] ?? '') === 'active') {
            $c[] = 'd.is_active = 1';
        } elseif (($f['status'] ?? '') === 'inactive') {
            $c[] = 'd.is_active = 0';
        }
        return [$c ? 'WHERE ' . implode(' AND ', $c) : '', $p];
    }

    /** Suggest the next doctor number: DOC-001, DOC-002 ... */
    public static function nextNumber(): string
    {
        $max = (int) self::db()->fetchValue("SELECT MAX(CAST(SUBSTRING(doctor_number, 5) AS UNSIGNED)) FROM doctors WHERE doctor_number LIKE 'DOC-%'");
        return sprintf('DOC-%03d', $max + 1);
    }

    /**
     * FR-ADM-006 / 007 / 008: create the login account and the doctor record
     * (and visiting details) in one transaction. Returns the doctor id.
     */
    public static function create(array $staff, array $doc, ?array $visit, string $tempPassword): int
    {
        return self::db()->transaction(function ($db) use ($staff, $doc, $visit, $tempPassword): int {
            $staff['role_id'] = Staff::roleId('doctor');
            $staffId = Staff::create($staff, $tempPassword);
            $id = $db->insert(
                'INSERT INTO doctors (staff_id, doctor_number, consulting_room, employment_type) VALUES (?, ?, ?, ?)',
                [$staffId, $doc['doctor_number'], $doc['consulting_room'], $doc['employment_type']]
            );
            if ($doc['employment_type'] === 'visiting') {
                self::saveVisit($id, $visit);
            }
            return $id;
        });
    }

    /** FR-ADM-010: update; switching type adds/removes the visiting details. */
    public static function update(int $id, int $staffId, array $staff, array $doc, ?array $visit): void
    {
        self::db()->transaction(function ($db) use ($id, $staffId, $staff, $doc, $visit): void {
            $db->execute(
                'UPDATE staff SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE id = ?',
                [$staff['first_name'], $staff['last_name'], $staff['email'], $staff['phone'], $staffId]
            );
            $db->execute(
                'UPDATE doctors SET doctor_number = ?, consulting_room = ?, employment_type = ? WHERE id = ?',
                [$doc['doctor_number'], $doc['consulting_room'], $doc['employment_type'], $id]
            );
            if ($doc['employment_type'] === 'visiting') {
                self::saveVisit($id, $visit);
            } else {
                $db->execute('DELETE FROM visiting_doctors WHERE doctor_id = ?', [$id]);
            }
        });
    }

    private static function saveVisit(int $doctorId, array $visit): void
    {
        self::db()->execute(
            'INSERT INTO visiting_doctors (doctor_id, next_visit_date, next_visit_start, next_visit_duration_mins)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE next_visit_date = VALUES(next_visit_date),
                                     next_visit_start = VALUES(next_visit_start),
                                     next_visit_duration_mins = VALUES(next_visit_duration_mins)',
            [$doctorId, $visit['next_visit_date'], $visit['next_visit_start'], (int) $visit['next_visit_duration_mins']]
        );
    }

    /** FR-ADM-011: deactivate/reactivate doctor and their login together. */
    public static function setActive(int $id, int $staffId, bool $active): void
    {
        self::db()->transaction(function ($db) use ($id, $staffId, $active): void {
            $db->execute('UPDATE doctors SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
            $db->execute('UPDATE staff SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $staffId]);
        });
    }

    /** A doctor with patients or appointments can only be deactivated, never deleted. */
    public static function hasRecords(int $id): bool
    {
        return (int) self::db()->fetchValue(
            'SELECT (SELECT COUNT(*) FROM patients WHERE registered_doctor_id = ?) + (SELECT COUNT(*) FROM appointments WHERE doctor_id = ?)',
            [$id, $id]
        ) > 0;
    }

    public static function delete(int $id, int $staffId): void
    {
        self::db()->transaction(function ($db) use ($id, $staffId): void {
            $db->execute('DELETE FROM doctors WHERE id = ?', [$id]);   // cascades visiting + unavailability; audit log keeps entries (staff_id set NULL)
            $db->execute('DELETE FROM staff WHERE id = ?', [$staffId]);
        });
    }

    /** Future live appointments - shown as a warning before deactivating. */
    public static function upcomingAppointments(int $id): int
    {
        return (int) self::db()->fetchValue(
            "SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date >= CURDATE() AND status = 'booked'",
            [$id]
        );
    }

    // ---- Away periods (drive FR-APP-005) -----------------------------------

    public static function unavailability(int $doctorId): array
    {
        return self::db()->fetchAll(
            'SELECT * FROM doctor_unavailability WHERE doctor_id = ? AND date_to >= CURDATE() ORDER BY date_from',
            [$doctorId]
        );
    }

    public static function addUnavailability(int $doctorId, string $from, string $to, ?string $reason): void
    {
        self::db()->insert(
            'INSERT INTO doctor_unavailability (doctor_id, date_from, date_to, reason) VALUES (?, ?, ?, ?)',
            [$doctorId, $from, $to, $reason]
        );
    }

    public static function deleteUnavailability(int $doctorId, int $id): void
    {
        self::db()->execute('DELETE FROM doctor_unavailability WHERE id = ? AND doctor_id = ?', [$id, $doctorId]);
    }
}
