<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Builds a patient's story as a timeline: registration, then one entry per
 * visit showing each step (booked -> checked in -> seen by doctor -> paid,
 * or cancelled / did not attend), newest first.
 *
 * Clinical details (diagnosis, notes, medicines) are only included when
 * $clinical is true - i.e. for doctors and the administrator. Front-desk
 * staff see the same story without the medical content.
 */
final class PatientTimeline extends Model
{
    /** @return array<string, array<int, array>> entries grouped by "Month Year" */
    public static function build(int $patientId, bool $clinical): array
    {
        $patient = Patient::find($patientId);
        if (!$patient) {
            return [];
        }

        $appointments  = Appointment::forPatient($patientId, 500);
        $consultations = [];
        foreach (Consultation::historyForPatient($patientId) as $c) {
            $consultations[(int) $c['appointment_id']] = $c;
        }
        $payments = [];
        foreach (self::db()->fetchAll(
            "SELECT pay.*, pm.name AS method_name, c.appointment_id
               FROM payments pay
               JOIN payment_methods pm ON pm.id = pay.payment_method_id
               JOIN consultations c    ON c.id = pay.consultation_id
               JOIN appointments a     ON a.id = c.appointment_id
              WHERE a.patient_id = ?",
            [$patientId]
        ) as $p) {
            $payments[(int) $p['appointment_id']] = $p;
        }

        $entries = [];
        $now     = time();

        foreach ($appointments as $a) {
            $id    = (int) $a['id'];
            $at    = strtotime($a['appointment_date'] . ' ' . $a['start_time']);
            $steps = [[
                'icon'  => 'calendar-plus',
                'label' => 'Booked',
                'when'  => $a['booked_at'],
                'by'    => $a['booked_by_name'],
            ]];
            $entry = [
                'at'      => $at,
                'id'      => $id,
                'doctor'  => $a['doctor_name'],
                'room'    => $a['consulting_room'],
                'rx'      => [],
                'notes'   => null,
            ];

            if ($a['status'] === Appointment::CANCELLED) {
                $moved = str_starts_with((string) $a['cancel_reason'], 'Rescheduled');
                $steps[] = ['icon' => 'x-circle', 'label' => $moved ? 'Moved' : 'Cancelled', 'when' => $a['cancelled_at'], 'by' => $a['cancelled_by_name'], 'note' => $a['cancel_reason']];
                $entry += ['type' => 'cancelled', 'icon' => $moved ? 'arrow-left-right' : 'calendar-x',
                           'title' => $moved ? 'Appointment rescheduled' : 'Appointment cancelled'];
            } elseif ($a['status'] === Appointment::BOOKED) {
                if ($at >= $now - 3600) {
                    $entry += ['type' => 'upcoming', 'icon' => 'calendar-event', 'title' => 'Upcoming appointment'];
                } else {
                    $steps[] = ['icon' => 'person-x', 'label' => 'Did not attend', 'when' => null];
                    $entry += ['type' => 'cancelled', 'icon' => 'person-x', 'title' => 'Missed appointment'];
                }
            } else {
                $steps[] = ['icon' => 'person-check', 'label' => 'Checked in', 'when' => $a['checked_in_at'], 'by' => $a['checked_in_by_name']];
                $c = $consultations[$id] ?? null;
                if ($c) {
                    $steps[] = ['icon' => 'clipboard2-pulse', 'label' => 'Seen by doctor', 'when' => $c['created_at'], 'by' => $a['doctor_name']];
                    if ($clinical) {
                        $entry['notes'] = $c['notes'];
                        $entry['rx']    = $c['prescriptions'];
                    }
                    $pay = $payments[$id] ?? null;
                    if ($pay) {
                        $steps[] = ['icon' => 'cash-coin', 'label' => 'Paid ' . money($pay['amount']), 'when' => $pay['paid_at'],
                                    'note' => $pay['method_name'] . ' · ' . $pay['receipt_number'], 'link' => '/payments/' . $pay['id']];
                        $entry += ['type' => 'paid', 'icon' => 'check2-circle'];
                    } else {
                        $steps[] = ['icon' => 'hourglass-split', 'label' => 'Awaiting payment', 'when' => null];
                        $entry += ['type' => 'consult', 'icon' => 'clipboard2-pulse'];
                    }
                    $entry['title'] = $clinical ? $c['diagnosis'] : 'Consultation';
                } else {
                    $entry += ['type' => 'checkin', 'icon' => 'person-check', 'title' => 'Waiting to see the doctor'];
                }
            }

            $entry['steps'] = $steps;
            $entries[] = $entry;
        }

        $entries[] = [
            'at'     => strtotime($patient['created_at']),
            'id'     => 0,
            'type'   => 'registered',
            'icon'   => 'person-plus',
            'title'  => 'Registered at ChikondiCare',
            'doctor' => $patient['doctor_name'],
            'room'   => null,
            'steps'  => [['icon' => 'person-vcard', 'label' => 'Patient number ' . $patient['patient_number'], 'when' => $patient['created_at'], 'by' => $patient['registered_by_name']]],
            'rx'     => [],
            'notes'  => null,
        ];

        // Upcoming visits first (soonest at the top), then history newest first.
        usort($entries, function ($x, $y) {
            $ux = $x['type'] === 'upcoming';
            $uy = $y['type'] === 'upcoming';
            if ($ux !== $uy) {
                return $ux ? -1 : 1;
            }
            return $ux ? $x['at'] <=> $y['at'] : $y['at'] <=> $x['at'];
        });

        $grouped = [];
        foreach ($entries as $e) {
            $label = $e['type'] === 'upcoming' ? 'Upcoming' : date('F Y', $e['at']);
            $grouped[$label][] = $e;
        }
        return $grouped;
    }
}
