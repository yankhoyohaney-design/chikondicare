<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Patients and their next of kin (FR-PAT-001..015, FR-SRCH-001, 007).
 */
final class Patient extends Model
{
    private const SELECT = "SELECT p.*,
                                   CONCAT(p.first_name, ' ', p.last_name) AS full_name,
                                   CONCAT('Dr ', s.first_name, ' ', s.last_name) AS doctor_name,
                                   CONCAT(rs.first_name, ' ', rs.last_name) AS registered_by_name
                              FROM patients p
                              JOIN doctors d ON d.id = p.registered_doctor_id
                              JOIN staff s   ON s.id = d.staff_id
                              JOIN staff rs  ON rs.id = p.registered_by";

    public static function find(int $id): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE p.id = ?', [$id]);
    }

    public static function findByNumber(string $number): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE p.patient_number = ?', [strtoupper(trim($number))]);
    }

    public static function nextOfKin(int $patientId): ?array
    {
        return self::db()->fetch('SELECT * FROM next_of_kin WHERE patient_id = ? ORDER BY id LIMIT 1', [$patientId]);
    }

    /**
     * FR-PAT-001..010: register a patient. Runs in a transaction so the
     * patient, their generated number and next of kin are saved together or not at all.
     * The number is built from the auto-increment id, so it is always unique
     * (and the UNIQUE index on patient_number guarantees it).
     *
     * @return array{0:int,1:string} [id, patient number]
     */
    public static function register(array $p, array $kin, int $staffId): array
    {
        return self::db()->transaction(function ($db) use ($p, $kin, $staffId): array {
            $id = $db->insert(
                'INSERT INTO patients (first_name, last_name, date_of_birth, gender, address, phone, registered_doctor_id, registered_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$p['first_name'], $p['last_name'], $p['date_of_birth'], $p['gender'], $p['address'],
                 $p['phone'], (int) $p['registered_doctor_id'], $staffId]
            );
            $number = sprintf('CC-%s-%06d', date('Y'), $id);
            $db->execute('UPDATE patients SET patient_number = ? WHERE id = ?', [$number, $id]);

            $db->insert(
                'INSERT INTO next_of_kin (patient_id, full_name, relationship, phone) VALUES (?, ?, ?, ?)',
                [$id, $kin['full_name'], $kin['relationship'], $kin['phone']]
            );
            return [$id, $number];
        });
    }

    /** FR-PAT-015: update registration details + next of kin. */
    public static function update(int $id, array $p, array $kin): void
    {
        self::db()->transaction(function ($db) use ($id, $p, $kin): void {
            $db->execute(
                'UPDATE patients SET first_name = ?, last_name = ?, date_of_birth = ?, gender = ?, address = ?,
                                     phone = ?, registered_doctor_id = ?
                  WHERE id = ?',
                [$p['first_name'], $p['last_name'], $p['date_of_birth'], $p['gender'], $p['address'],
                 $p['phone'], (int) $p['registered_doctor_id'], $id]
            );
            $existing = $db->fetchValue('SELECT id FROM next_of_kin WHERE patient_id = ? ORDER BY id LIMIT 1', [$id]);
            if ($existing) {
                $db->execute(
                    'UPDATE next_of_kin SET full_name = ?, relationship = ?, phone = ? WHERE id = ?',
                    [$kin['full_name'], $kin['relationship'], $kin['phone'], (int) $existing]
                );
            } else {
                $db->insert(
                    'INSERT INTO next_of_kin (patient_id, full_name, relationship, phone) VALUES (?, ?, ?, ?)',
                    [$id, $kin['full_name'], $kin['relationship'], $kin['phone']]
                );
            }
        });
    }

    /**
     * FR-APP-001 / 002: receptionist looks a patient up by patient number
     * and/or date of birth (optionally narrowed by name).
     */
    public static function lookup(?string $number, ?string $dob, ?string $name, int $limit = 20): array
    {
        $where  = [];
        $params = [];
        if ($number) {
            $where[] = 'p.patient_number = :number';
            $params['number'] = strtoupper($number);
        }
        if ($dob) {
            $where[] = 'p.date_of_birth = :dob';
            $params['dob'] = $dob;
        }
        if ($name) {
            $where[] = "(CONCAT(p.first_name, ' ', p.last_name) LIKE :name OR p.last_name LIKE :name2)";
            $params['name']  = '%' . $name . '%';
            $params['name2'] = '%' . $name . '%';
        }
        if (!$where) {
            return [];
        }
        $params['limit'] = $limit;
        return self::db()->fetchAll(
            self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY p.last_name, p.first_name LIMIT :limit',
            $params
        );
    }

    // ------------------------------------------------------------------
    // Search list (FR-PAT-011..014, FR-SRCH-001, 007)
    // ------------------------------------------------------------------

    public static function search(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::where($filters);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(
            self::SELECT . " $where ORDER BY p.created_at DESC, p.id DESC LIMIT :limit OFFSET :offset",
            $params
        );
    }

    public static function count(array $filters): int
    {
        [$where, $params] = self::where($filters);
        return (int) self::db()->fetchValue("SELECT COUNT(*) FROM patients p $where", $params);
    }

    private static function where(array $f): array
    {
        $clauses = [];
        $params  = [];
        if (!empty($f['q'])) {
            $clauses[] = "(p.patient_number = :q_num OR CONCAT(p.first_name, ' ', p.last_name) LIKE :q_name OR p.phone = :q_phone)";
            $params['q_num']   = strtoupper($f['q']);
            $params['q_name']  = '%' . $f['q'] . '%';
            $params['q_phone'] = $f['q'];
        }
        if (!empty($f['dob'])) {
            $clauses[] = 'p.date_of_birth = :dob';
            $params['dob'] = $f['dob'];
        }
        if (!empty($f['gender'])) {
            $clauses[] = 'p.gender = :gender';
            $params['gender'] = $f['gender'];
        }
        if (!empty($f['doctor_id'])) {
            $clauses[] = 'p.registered_doctor_id = :doctor_id';
            $params['doctor_id'] = (int) $f['doctor_id'];
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    /** Patients a doctor has seen (completed appointment with them). */
    public static function seenByDoctor(int $doctorId, string $q, int $limit, int $offset): array
    {
        [$where, $params] = self::seenWhere($doctorId, $q);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(
            "SELECT p.*, CONCAT(p.first_name, ' ', p.last_name) AS full_name,
                    MAX(a.appointment_date) AS last_seen, COUNT(*) AS visits
               FROM patients p
               JOIN appointments a ON a.patient_id = p.id
              $where
              GROUP BY p.id
              ORDER BY last_seen DESC
              LIMIT :limit OFFSET :offset",
            $params
        );
    }

    public static function countSeenByDoctor(int $doctorId, string $q): int
    {
        [$where, $params] = self::seenWhere($doctorId, $q);
        return (int) self::db()->fetchValue(
            "SELECT COUNT(DISTINCT p.id) FROM patients p JOIN appointments a ON a.patient_id = p.id $where",
            $params
        );
    }

    public static function hasBeenSeenBy(int $patientId, int $doctorId): bool
    {
        return (int) self::db()->fetchValue(
            "SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND doctor_id = ? AND status IN ('checked_in', 'completed')",
            [$patientId, $doctorId]
        ) > 0;
    }

    private static function seenWhere(int $doctorId, string $q): array
    {
        $where  = "WHERE a.doctor_id = :doc AND a.status IN ('checked_in', 'completed')";
        $params = ['doc' => $doctorId];
        if ($q !== '') {
            $where .= " AND (p.patient_number = :q_num OR CONCAT(p.first_name, ' ', p.last_name) LIKE :q_name)";
            $params['q_num']  = strtoupper($q);
            $params['q_name'] = '%' . $q . '%';
        }
        return [$where, $params];
    }

    /**
     * Quick type-ahead search for the Ctrl+K palette: number or phone prefix, or any part of the name.
     * A doctor only finds patients they have checked in or seen (same rule as My patients).
     */
    public static function quickFind(string $q, ?int $doctorId = null, int $limit = 6): array
    {
        $sql = "SELECT p.id, p.patient_number, p.first_name, p.last_name, p.gender, p.date_of_birth, p.phone
                  FROM patients p
                 WHERE (p.patient_number LIKE :num OR p.phone LIKE :phone
                        OR CONCAT(p.first_name, ' ', p.last_name) LIKE :name)";
        $params = ['num' => strtoupper($q) . '%', 'phone' => $q . '%', 'name' => '%' . $q . '%'];
        if ($doctorId !== null) {
            $sql .= " AND EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = p.id AND a.doctor_id = :doc
                                  AND a.status IN ('checked_in', 'completed'))";
            $params['doc'] = $doctorId;
        }
        $params['limit'] = $limit;
        return self::db()->fetchAll($sql . ' ORDER BY p.last_name, p.first_name LIMIT :limit', $params);
    }

    public static function age(string $dob): int
    {
        return (new \DateTime($dob))->diff(new \DateTime('today'))->y;
    }    public static function forDoctor(int $doctorId): array
    {
        return self::db()->fetchAll(
            'SELECT p.patient_number, p.first_name, p.last_name, p.gender, p.date_of_birth, p.phone
             FROM patients p
             WHERE p.registered_doctor_id = ?
             ORDER BY p.last_name ASC, p.first_name ASC',
            [$doctorId]
        );
    }

}
