<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\ApiController;
use App\Core\Database;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\FeeSetting;

/**
 * Home dashboard (Owner: Yankho). Like the OpenMRS 3 home screen, each role lands on
 * its own work for today: summary tiles plus the list it acts on.
 */
final class DashboardController extends ApiController
{
    /**
     * GET /api/dashboard - the signed-in role's home data. The frontend asks again every
     * 5 seconds to keep queues live; these automatic requests do not extend the session.
     */
    public function index(): array
    {
        return self::build() + ['role' => Auth::role(), 'time' => date('H:i:s')];
    }

    public static function build(): array
    {
        $db    = Database::getInstance();
        $count = fn(string $sql, array $p = []) => (int) $db->fetchValue($sql, $p);
        $today = date('Y-m-d');
        $data  = ['stats' => []];

        switch (Auth::role()) {
            case Auth::ROLE_RECEPTIONIST:
                $data['stats'] = [
                    ['Booked today',        $count("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status <> 'cancelled'", [$today]), 'calendar-check', '/appointments?date_from=' . $today . '&date_to=' . $today],
                    ['Next 7 days',         $count("SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN ? AND DATE_ADD(?, INTERVAL 7 DAY) AND status = 'booked'", [$today, $today]), 'calendar-week', '/appointments?status=booked&date_from=' . $today],
                    ['Cancelled today',     $count("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status = 'cancelled'", [$today]), 'calendar-x', '/appointments?status=cancelled&date_from=' . $today . '&date_to=' . $today],
                    ['Registered patients', $count('SELECT COUNT(*) FROM patients'), 'person-vcard', '/patients'],
                ];
                $data['todayAppointments'] = Appointment::today();
                break;

            case Auth::ROLE_ATTENDANT:
                $unpaid = Consultation::awaitingPayment();
                $data['stats'] = [
                    ['Expected, not arrived', $count("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status = 'booked'", [$today]), 'hourglass-split', '/checkin?status=booked'],
                    ['Checked in',            $count("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status = 'checked_in'", [$today]), 'person-check', '/checkin?status=checked_in'],
                    ['Awaiting payment',      count($unpaid), 'cash-stack', '/payments/pending'],
                    ['Registered today',      $count('SELECT COUNT(*) FROM patients WHERE DATE(created_at) = ?', [$today]), 'person-plus', '/patients'],
                ];
                $data['expected'] = Appointment::today(null, Appointment::BOOKED);
                $data['unpaid']   = array_slice($unpaid, 0, 6);
                break;

            case Auth::ROLE_DOCTOR:
                $doc  = (int) Auth::doctorId();
                $rows = Appointment::doctorToday($doc);
                $data['stats'] = [
                    ['Waiting for you', count(array_filter($rows, fn($r) => $r['status'] === Appointment::CHECKED_IN)), 'person-lines-fill', '/consultations'],
                    ['Seen today',      count(array_filter($rows, fn($r) => $r['status'] === Appointment::COMPLETED)), 'clipboard2-check', '/consultations'],
                    ['Booked today',    $count("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND status <> 'cancelled'", [$doc, $today]), 'calendar-day', '/appointments'],
                    ['Not yet arrived', $count("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND status = 'booked'", [$doc, $today]), 'hourglass-split', '/appointments?status=booked&date_from=' . $today . '&date_to=' . $today],
                ];
                $data['waiting'] = array_values(array_filter($rows, fn($r) => $r['status'] === Appointment::CHECKED_IN));
                $data['done']    = array_values(array_filter($rows, fn($r) => $r['status'] === Appointment::COMPLETED));
                break;

            case Auth::ROLE_ADMIN:
                $fee = FeeSetting::current();
                $data['stats'] = [
                    ['Appointments today', $count("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status <> 'cancelled'", [$today]), 'calendar3', '/appointments?date_from=' . $today . '&date_to=' . $today],
                    ['Collected today',    money((float) $db->fetchValue('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE DATE(paid_at) = ?', [$today])), 'cash-coin', '/payments?date_from=' . $today . '&date_to=' . $today],
                    ['Active doctors',     $count('SELECT COUNT(*) FROM doctors WHERE is_active = 1'), 'person-badge', '/admin/doctors?status=active'],
                    ['Current fee',        $fee ? money($fee['amount']) : 'Not set', 'tags', '/admin/fees'],
                ];
                $data['byStatus']       = $db->fetchAll('SELECT status, COUNT(*) AS n FROM appointments WHERE appointment_date = ? GROUP BY status', [$today]);
                $data['failedLogins']   = AuditLog::count(['action' => 'login_failed', 'date_from' => $today, 'date_to' => $today]);
                $data['recentActivity'] = AuditLog::search(['sign_ins_only' => true], 6, 0);
                break;
        }
        return $data;
    }
}
