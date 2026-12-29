<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Consultations and prescriptions (FR-CON-003..013).
 * Patient and doctor are reached through the appointment (3NF).
 */
final class Consultation extends Model
{
    private const SELECT = "SELECT c.*, a.appointment_date, a.start_time, a.patient_id, a.doctor_id,
                                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.patient_number,
                                   p.date_of_birth, p.gender,
                                   CONCAT('Dr ', ds.first_name, ' ', ds.last_name) AS doctor_name, d.doctor_number
                              FROM consultations c
                              JOIN appointments a ON a.id = c.appointment_id
                              JOIN patients p     ON p.id = a.patient_id
                              JOIN doctors d      ON d.id = a.doctor_id
                              JOIN staff ds       ON ds.id = d.staff_id";

    public static function find(int $id): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE c.id = ?', [$id]);
    }

    public static function findByAppointment(int $appointmentId): ?array
    {
        return self::db()->fetch(self::SELECT . ' WHERE c.appointment_id = ?', [$appointmentId]);
    }

    /**
     * FR-CON-005, 006, 012, 013: save the consultation and its prescriptions,
     * and mark the appointment completed - all in one transaction.
     * Returns the consultation id, or null if the appointment was not in the
     * checked-in state any more (e.g. saved twice in two tabs).
     *
     * @param array<int, array{medicine_id:int, dosage:string, frequency:string, duration:string}> $prescriptions
     */
    public static function record(int $appointmentId, string $diagnosis, ?string $notes, array $prescriptions): ?int
    {
        return self::db()->transaction(function ($db) use ($appointmentId, $diagnosis, $notes, $prescriptions): ?int {
            $changed = $db->execute(
                "UPDATE appointments SET status = 'completed' WHERE id = ? AND status = 'checked_in'",
                [$appointmentId]
            );
            if ($changed !== 1) {
                return null;
            }
            $id = $db->insert(
                'INSERT INTO consultations (appointment_id, diagnosis, notes) VALUES (?, ?, ?)',
                [$appointmentId, $diagnosis, $notes]
            );
            foreach ($prescriptions as $rx) {
                $db->insert(
                    'INSERT INTO prescriptions (consultation_id, medicine_id, dosage, frequency, duration) VALUES (?, ?, ?, ?, ?)',
                    [$id, $rx['medicine_id'], $rx['dosage'], $rx['frequency'], $rx['duration']]
                );
            }
            return $id;
        });
    }

    public static function prescriptions(int $consultationId): array
    {
        return self::db()->fetchAll(
            'SELECT rx.*, m.name AS medicine_name, m.form, m.strength
               FROM prescriptions rx
               JOIN medicines m ON m.id = rx.medicine_id
              WHERE rx.consultation_id = ?
              ORDER BY rx.id',
            [$consultationId]
        );
    }

    /**
     * FR-CON-011: a patient's full history - every consultation with its
     * prescriptions attached under 'prescriptions'. Newest first.
     */
    public static function historyForPatient(int $patientId): array
    {
        $consultations = self::db()->fetchAll(
            self::SELECT . ' WHERE a.patient_id = ? ORDER BY a.appointment_date DESC, a.start_time DESC',
            [$patientId]
        );
        if (!$consultations) {
            return [];
        }

        $ids          = array_column($consultations, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows         = self::db()->fetchAll(
            "SELECT rx.*, m.name AS medicine_name, m.form, m.strength
               FROM prescriptions rx
               JOIN medicines m ON m.id = rx.medicine_id
              WHERE rx.consultation_id IN ($placeholders)
              ORDER BY rx.id",
            array_map('intval', $ids)
        );
        $byConsultation = [];
        foreach ($rows as $r) {
            $byConsultation[$r['consultation_id']][] = $r;
        }
        foreach ($consultations as &$c) {
            $c['prescriptions'] = $byConsultation[$c['id']] ?? [];
        }
        return $consultations;
    }

    /** FR-PAY-001 / 002: completed consultations that have not been paid yet. */
    public static function awaitingPayment(?string $q = null): array
    {
        $sql    = self::SELECT . ' LEFT JOIN payments pay ON pay.consultation_id = c.id WHERE pay.id IS NULL';
        $params = [];
        if ($q) {
            $sql .= " AND (p.patient_number = :num OR CONCAT(p.first_name, ' ', p.last_name) LIKE :name)";
            $params['num']  = strtoupper($q);
            $params['name'] = '%' . $q . '%';
        }
        return self::db()->fetchAll($sql . ' ORDER BY c.created_at DESC LIMIT 100', $params);
    }

    public static function isPaid(int $consultationId): bool
    {
        return (int) self::db()->fetchValue('SELECT COUNT(*) FROM payments WHERE consultation_id = ?', [$consultationId]) > 0;
    }
}
