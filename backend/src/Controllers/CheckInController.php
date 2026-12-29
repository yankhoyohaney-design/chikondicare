<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Models\Appointment;

/**
 * Check-in on arrival (FR-CHK-001..008). Owner: Grace.
 *
 *   POST /api/appointments/{id}/check-in   mark the patient as arrived
 *
 * (Today's list for the desk is GET /api/appointments/today.)
 */
final class CheckInController extends ApiController
{
    public function store(int $id): array
    {
        Appointment::find($id) ?? throw new HttpException(404, 'Appointment not found.');
        if ($error = Appointment::checkIn($id, (int) Auth::id())) {
            throw new HttpException(409, $error);   // wrong day, already checked in, cancelled...
        }
        $a = Appointment::find($id);
        return $a + [
            'message' => "{$a['patient_name']} checked in at " . date('H:i') . ". Please wait for {$a['doctor_name']} ({$a['consulting_room']}).",
        ];
    }
}
