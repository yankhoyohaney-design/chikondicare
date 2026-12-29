<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\SlotUnavailableException;
use App\Core\ValidationException;
use App\Models\Appointment;
use App\Models\ClinicSetting;
use App\Models\Doctor;
use App\Models\Patient;
use App\Reports\Excel;
use App\Reports\Pdf;
use App\Services\SlotService;

/**
 * Appointments REST resource (FR-APP-001..015, FR-SRCH-002..005, 008, 010, 011). Owner: Yankho.
 *
 *   GET    /api/appointments                    list with search, filters, pages
 *   GET    /api/appointments/{id}               one appointment
 *   GET    /api/appointments/availability       free slots for a doctor and date
 *   POST   /api/appointments                    book (201 Created)
 *   POST   /api/appointments/{id}/reschedule    move to a new slot (201, returns the new appointment)
 *   POST   /api/appointments/{id}/cancellation  cancel with a reason
 *   GET    /api/appointments/today              today's list (check-in desk)
 *   GET    /api/appointments/daily              daily list per doctor (+ .pdf / .xlsx)
 *   GET    /api/appointments/{id}/confirmation.pdf
 */
final class AppointmentController extends ApiController
{
    public function index(): array
    {
        $filters = $this->listFilters();

        // A doctor only ever sees their own appointments, whatever doctor_id is asked for.
        if (Auth::hasRole(Auth::ROLE_DOCTOR)) {
            $filters['doctor_id'] = (int) Auth::doctorId();
        }

        $p    = Paginator::fromRequest(Appointment::count($filters));
        $rows = Appointment::search($filters, $p->perPage, $p->offset);
        return $this->paged(array_map([$this, 'present'], $rows), $p, ['filters' => $filters]);
    }

    public function show(int $id): array
    {
        return $this->present($this->findAuthorised($id));
    }

    /** Today's appointments for the check-in desk, optionally for one patient number (FR-CHK-001..007). */
    public function today(): array
    {
        $number  = strtoupper($this->query('number'));
        $status  = $this->query('status');
        $status  = array_key_exists($status, Appointment::STATUSES) ? $status : '';
        $patient = null;
        $notice  = null;

        if ($number !== '') {
            $patient = Patient::findByNumber($number);
            if (!$patient) {
                $notice = "No patient is registered with number $number. Check the number on the patient's card.";
            }
        }

        $rows = ($number !== '' && !$patient) ? [] : Appointment::today($number ?: null, $status ?: null);
        if ($patient && !$rows) {
            $notice = $patient['full_name'] . ' has no appointment today. Send them to reception to book.';
        }

        return [
            'data'    => array_map([$this, 'present'], $rows),
            'patient' => $patient,
            'notice'  => $notice,
            'counts'  => array_count_values(array_column(Appointment::today(), 'status')),
        ];
    }

    // ------------------------------------------------------------------
    // Booking (FR-APP-003..010)
    // ------------------------------------------------------------------

    /**
     * Everything the booking screen needs for one patient, doctor and date:
     * the slots (free or taken), why a day is unavailable, the next free day
     * and - when the doctor is full - other doctors with space (FR-APP-005).
     */
    public function availability(): array
    {
        $patient = Patient::find((int) $this->query('patient_id')) ?? throw new HttpException(404, 'Patient not found.');
        $slots   = new SlotService();
        $moving  = $this->movingAppointment((int) $this->query('reschedule'), (int) $patient['id']);
        $ignore  = $moving ? (int) $moving['id'] : null;

        $ownDoctor = Doctor::find((int) $patient['registered_doctor_id']);
        $doctor    = Doctor::find((int) $this->query('doctor_id')) ?? $ownDoctor;

        $date = $this->queryDate('date')
            ?: ($slots->nextAvailableDate($doctor, date('Y-m-d'), $ignore) ?? date('Y-m-d'));

        $dateError   = $slots->dateError($date);
        $doctorSlots = $dateError ? [] : $slots->slotsFor($doctor, $date, $ignore);
        $hasFree     = (bool) array_filter($doctorSlots, fn($s) => $s['free']);
        $showOthers  = !$dateError && (!$hasFree || $this->query('others') === '1');

        return [
            'patient'      => $patient,
            'own_doctor'   => $ownDoctor,
            'doctor'       => $doctor,
            'date'         => $date,
            'min_date'     => date('Y-m-d'),
            'max_date'     => $slots->maxDate(),
            'unavailable'  => $dateError ?? $slots->unavailableReason($doctor, $date),
            'slots'        => $doctorSlots,
            'has_free'     => $hasFree,
            'next_date'    => $hasFree ? null : $slots->nextAvailableDate($doctor, date('Y-m-d', strtotime("$date +1 day")), $ignore),
            'show_others'  => $showOthers,
            'alternatives' => $showOthers ? $slots->alternatives($date, (int) $doctor['id'], $ignore) : [],
            'upcoming'     => Appointment::upcomingForPatient((int) $patient['id']),
            'slot_minutes' => $slots->slotMinutes(),
            'moving'       => $moving ? $this->present($moving) : null,
        ];
    }

    /**
     * Booking step 1 (FR-APP-001, 002): find the patient by number, or by date of birth
     * (optionally with a name). A name alone is refused - it does not confirm identity.
     */
    public function findPatient(): array
    {
        $number = strtoupper($this->query('number'));
        $dob    = $this->queryDate('dob');
        $name   = mb_substr($this->query('name'), 0, 60);

        if ($number === '' && !$dob && $name === '') {
            throw new ValidationException(['number' => ['Enter a patient number, or a date of birth (optionally with a name).']],
                'Enter a patient number, or a date of birth (optionally with a name).');
        }
        if ($this->query('dob') !== '' && !$dob) {
            throw new ValidationException(['dob' => ['Date of birth is not a valid date.']], 'Date of birth is not a valid date.');
        }
        if ($number === '' && !$dob) {
            throw new ValidationException(['dob' => ['Add the date of birth to confirm identity.']],
                'Searching by name alone is not allowed when booking - add the date of birth to confirm identity.');
        }
        return ['data' => Patient::lookup($number ?: null, $dob ?: null, $name ?: null)];
    }

    /** POST /api/appointments -> 201 with the new appointment. */
    public function store(): array
    {
        [$patientId, $doctor, $date, $time] = $this->checkedSlot(null);

        $id = Appointment::create($patientId, (int) $doctor['id'], $date, $time, (int) Auth::id());
        if ($id === null) {
            // Lost a race with another receptionist: the database's unique key caught it.
            throw new SlotUnavailableException("Someone else just booked the $time slot. Please choose another.");
        }

        $this->status(201);
        return $this->present(Appointment::find($id));
    }

    /** POST /api/appointments/{id}/reschedule: cancel + rebook in ONE transaction -> 201 with the new appointment. */
    public function reschedule(int $id): array
    {
        $old = Appointment::find($id) ?? throw new HttpException(404, 'Appointment not found.');
        if ($old['status'] !== Appointment::BOOKED) {
            throw new HttpException(409, 'Only booked appointments can be rescheduled.');
        }
        [, $doctor, $date, $time] = $this->checkedSlot($old);

        $newId = Appointment::reschedule($id, (int) $doctor['id'], $date, $time, (int) Auth::id());
        if ($newId === null) {
            throw new SlotUnavailableException("The $time slot was just taken. The original appointment was kept - please choose another time.");
        }

        $this->status(201);
        return $this->present(Appointment::find($newId));
    }

    /** POST /api/appointments/{id}/cancellation {reason} */
    public function cancel(int $id): array
    {
        $appt = Appointment::find($id) ?? throw new HttpException(404, 'Appointment not found.');
        $data = $this->validate(['reason' => 'required|min:3|max:255'], ['reason' => 'Cancellation reason']);

        if ($appt['status'] !== Appointment::BOOKED) {
            throw new HttpException(409, 'Only booked appointments can be cancelled (this one is '
                . Appointment::STATUSES[$appt['status']] . ').');
        }
        if (!Appointment::cancel($id, $data['reason'], (int) Auth::id())) {
            throw new HttpException(409, 'This appointment could not be cancelled - its status just changed. Please refresh.');
        }
        return $this->present(Appointment::find($id));
    }

    /**
     * Validates a booking request and every business rule (FR-APP-004, 006, 008..010).
     * $moving = the appointment being rescheduled (its own slot doesn't count as taken).
     */
    private function checkedSlot(?array $moving): array
    {
        $data = $this->validate([
            'patient_id'       => $moving ? 'nullable' : 'required|integer|exists:patients,id',
            'doctor_id'        => 'required|integer|exists:doctors,id',
            'appointment_date' => 'required|date|after_or_today',
            'start_time'       => 'required|time',
        ], ['appointment_date' => 'Appointment date', 'start_time' => 'Time slot', 'doctor_id' => 'Doctor']);

        $patientId = $moving ? (int) $moving['patient_id'] : (int) $data['patient_id'];
        $doctor    = Doctor::find((int) $data['doctor_id']);
        $date      = $data['appointment_date'];
        $time      = substr($data['start_time'], 0, 5);
        $ignore    = $moving ? (int) $moving['id'] : null;
        $slots     = new SlotService();

        if ($err = $slots->dateError($date) ?? $slots->unavailableReason($doctor, $date)) {
            throw new ValidationException(['appointment_date' => [$err]], $err);
        }
        if (!$slots->isFree($doctor, $date, $time, $ignore)) {
            throw new SlotUnavailableException("The $time slot is no longer available. Please choose another.");
        }
        if (Appointment::patientHasClash($patientId, $date, $time, $ignore)) {
            throw new HttpException(409, 'This patient already has an appointment at that date and time.');
        }
        if (Appointment::patientHasDoctorSameDay($patientId, (int) $doctor['id'], $date, $ignore)) {
            throw new HttpException(409, 'This patient is already booked with ' . $doctor['name'] . ' on that day.');
        }
        return [$patientId, $doctor, $date, $time];
    }

    private function movingAppointment(int $id, int $patientId): ?array
    {
        if (!$id) {
            return null;
        }
        $a = Appointment::find($id);
        if (!$a || (int) $a['patient_id'] !== $patientId || $a['status'] !== Appointment::BOOKED) {
            throw new HttpException(409, 'That appointment can no longer be rescheduled.');
        }
        return $a;
    }

    // ------------------------------------------------------------------
    // Daily list per doctor + reports
    // ------------------------------------------------------------------

    public function daily(): array
    {
        [$date, $doctor, $rows] = $this->dailyData();
        return [
            'date'   => $date,
            'doctor' => $doctor,
            'data'   => array_map([$this, 'present'], $rows),
            'counts' => array_count_values(array_column($rows, 'status')),
        ];
    }

    /** GET /api/appointments/daily.pdf - streams a PDF file. */
    public function dailyPdf(): void
    {
        [$date, $doctor, $rows] = $this->dailyData();
        $doctor ?? throw new HttpException(404, 'Choose a doctor first.');
        Pdf::stream('reports/daily_appointments_pdf', [
            'doctor'     => $doctor,
            'date'       => $date,
            'rows'       => $rows,
            'counts'     => array_count_values(array_column($rows, 'status')),
            'clinicName' => ClinicSetting::clinicName(),
        ], "daily-appointments_{$doctor['doctor_number']}_{$date}.pdf");
    }

    /** GET /api/appointments/daily.xlsx - streams an Excel workbook. */
    public function dailyExcel(): void
    {
        [$date, $doctor, $rows] = $this->dailyData();
        $doctor ?? throw new HttpException(404, 'Choose a doctor first.');

        $data = [];
        foreach ($rows as $i => $r) {
            $data[] = [$i + 1, fmt_time($r['start_time']), $r['patient_number'], $r['patient_name'], ucfirst($r['gender']),
                       Patient::age($r['date_of_birth']), (string) ($r['patient_phone'] ?? ''), Appointment::STATUSES[$r['status']]];
        }
        $summary = ['Total appointments' => count($rows)];
        $counts  = array_count_values(array_column($rows, 'status'));
        foreach (Appointment::STATUSES as $code => $label) {
            $summary[$label] = $counts[$code] ?? 0;
        }

        Excel::download(
            'Daily appointment list',
            ['Doctor: ' . $doctor['name'] . ' (' . $doctor['doctor_number'] . ') - ' . $doctor['consulting_room'],
             'Date: ' . date('l, j F Y', strtotime($date))],
            ['#', 'Time', 'Patient no.', 'Patient name', 'Gender', 'Age', 'Phone', 'Status'],
            $data,
            "daily-appointments_{$doctor['doctor_number']}_{$date}.xlsx",
            $summary
        );
    }

    /** FR-APP-015: the booking confirmation as a PDF. */
    public function confirmationPdf(int $id): void
    {
        $appt = $this->findAuthorised($id);
        Auth::authorize($appt['status'] !== Appointment::CANCELLED);
        Pdf::stream('reports/confirmation_pdf', [
            'a'          => $appt,
            'ref'        => self::ref($appt),
            'clinicName' => ClinicSetting::clinicName(),
        ], 'appointment-' . self::ref($appt) . '.pdf');
    }

    /** Screen, PDF and Excel share this so all three always agree. Doctors only ever get their own list. */
    private function dailyData(): array
    {
        $date     = $this->queryDate('date') ?: date('Y-m-d');
        $doctorId = Auth::hasRole(Auth::ROLE_DOCTOR) ? (int) Auth::doctorId() : (int) $this->query('doctor_id');
        $doctor   = $doctorId ? Doctor::find($doctorId) : null;
        $rows     = $doctor ? Appointment::dailyForDoctor((int) $doctor['id'], $date) : [];
        return [$date, $doctor, $rows];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function listFilters(): array
    {
        $status = $this->query('status');
        return [
            'q'         => mb_substr($this->query('q'), 0, 60),
            'date_from' => $this->queryDate('date_from'),
            'date_to'   => $this->queryDate('date_to'),
            'doctor_id' => (int) $this->query('doctor_id') ?: '',
            'status'    => array_key_exists($status, Appointment::STATUSES) ? $status : '',
        ];
    }

    /** Load an appointment; doctors may only open their own. */
    private function findAuthorised(int $id): array
    {
        $appt = Appointment::find($id) ?? throw new HttpException(404, 'Appointment not found.');
        if (Auth::hasRole(Auth::ROLE_DOCTOR)) {
            Auth::authorize((int) $appt['doctor_id'] === Auth::doctorId());
        }
        return $appt;
    }

    /** Human-friendly reference shown on confirmations, e.g. APT-000042. */
    public static function ref(array $appt): string
    {
        return sprintf('APT-%06d', $appt['id']);
    }

    /** Adds the reference and readable status to an appointment row. */
    private function present(array $a): array
    {
        $a['ref']          = self::ref($a);
        $a['status_label'] = Appointment::STATUSES[$a['status']] ?? $a['status'];
        return $a;
    }
}
