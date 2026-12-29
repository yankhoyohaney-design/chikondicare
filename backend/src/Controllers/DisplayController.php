<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Database;
use App\Core\HttpException;
use App\Models\ClinicSetting;

/**
 * Waiting-room TV screen.
 *
 * The frontend's display.html (on a TV or spare laptop in the waiting area) polls
 * GET /api/display?key=... with the secret key from Clinic settings. Nobody logs in on that screen, so the
 * key stands in for a password, and only a short name ("Grace K.") plus the
 * last digits of the patient number are ever shown, never full details.
 *
 * When a doctor presses "Call" (or opens the consultation), the patient
 * appears under "Now serving" and the screen chimes and reads the call aloud.
 */
/* Owner: Yankho. */
final class DisplayController extends ApiController
{
    /** GET /api/display?key=... - the board the TV screen asks for every 4 seconds. */
    public function data(): array
    {
        $this->checkKey();
        return self::board() + ['clinic' => ClinicSetting::clinicName()];
    }

    /** Short, privacy-safe label: "Grace K. · 0042". */
    public static function label(string $first, string $last, string $number): string
    {
        $digits = preg_replace('/\D/', '', $number);
        return trim($first) . ' ' . mb_strtoupper(mb_substr(trim($last), 0, 1)) . '. · ' . substr($digits, -4);
    }

    public static function board(): array
    {
        $db = Database::getInstance();

        // One row per active doctor, with today's counts.
        $doctors = $db->fetchAll(
            "SELECT d.id, d.consulting_room, CONCAT('Dr ', s.first_name, ' ', s.last_name) AS name,
                    SUM(a.status = 'checked_in' AND a.called_at IS NULL) AS waiting,
                    SUM(a.status = 'completed')                         AS seen
               FROM doctors d
               JOIN staff s ON s.id = d.staff_id
          LEFT JOIN appointments a ON a.doctor_id = d.id AND a.appointment_date = CURDATE()
              WHERE d.is_active = 1
           GROUP BY d.id, d.consulting_room, s.first_name, s.last_name
           ORDER BY d.consulting_room, s.last_name"
        );

        // Today's patients who are waiting, or who have been called (even if their consultation
        // is already finished, so Recent calls keeps the history). Most recent call first.
        $rows = $db->fetchAll(
            "SELECT a.id, a.doctor_id, a.status, a.called_at, a.checked_in_at, p.first_name, p.last_name, p.patient_number
               FROM appointments a
               JOIN patients p ON p.id = a.patient_id
              WHERE a.appointment_date = CURDATE()
                AND (a.status = 'checked_in' OR (a.status = 'completed' AND a.called_at IS NOT NULL))
           ORDER BY a.called_at IS NULL, a.called_at DESC, a.checked_in_at"
        );

        $byDoctor = [];
        $calls    = [];
        foreach ($rows as $r) {
            $label = self::label($r['first_name'], $r['last_name'], $r['patient_number']);
            if ($r['called_at']) {
                $calls[] = ['id' => (int) $r['id'], 'doctor_id' => (int) $r['doctor_id'], 'label' => $label,
                            'first_name' => $r['first_name'], 'at' => $r['called_at'],
                            'active' => $r['status'] === 'checked_in'];   // still with the doctor
                // "With the doctor" = the newest call still in consultation (finished ones have left the room).
                if ($r['status'] === 'checked_in') {
                    $byDoctor[$r['doctor_id']]['serving'] ??= $label;
                }
            } else {
                $byDoctor[$r['doctor_id']]['queue'][] = $label;
            }
        }

        $out = [];
        foreach ($doctors as $d) {
            $out[] = [
                'id'      => (int) $d['id'],
                'name'    => $d['name'],
                'room'    => $d['consulting_room'],
                'serving' => $byDoctor[$d['id']]['serving'] ?? null,
                'next'    => array_slice($byDoctor[$d['id']]['queue'] ?? [], 0, 3),
                'waiting' => (int) $d['waiting'],
                'seen'    => (int) $d['seen'],
            ];
        }
        $rooms = array_column($out, 'room', 'id');
        $names = array_column($out, 'name', 'id');
        foreach ($calls as &$c) {
            $c['room']   = $rooms[$c['doctor_id']] ?? '';
            $c['doctor'] = $names[$c['doctor_id']] ?? '';
        }
        unset($c);

        return [
            'doctors' => $out,
            'calls'   => array_slice($calls, 0, 8),
            'waiting' => array_sum(array_column($out, 'waiting')),
            'time'    => date('H:i'),
        ];
    }

    private function checkKey(): string
    {
        $expected = (string) ClinicSetting::get('display_key', '');
        $given    = (string) ($_GET['key'] ?? '');
        if ($expected === '' || !hash_equals($expected, $given)) {
            throw new HttpException(403, 'This display link is not valid. Copy the current link from Clinic settings.');
        }
        return $given;
    }
}
