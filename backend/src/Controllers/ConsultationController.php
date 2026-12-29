<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicSetting;
use App\Models\Consultation;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientTimeline;
use App\Reports\Pdf;

/**
 * Consultations, prescriptions and medical records (FR-CON-001..013). Owner: Isaac.
 *
 *   GET  /api/consultations/queue              today's waiting + seen patients (doctor)
 *   GET  /api/consultations/new?appointment_id=  what the consultation form needs
 *   POST /api/consultations                    save consultation + prescriptions (201)
 *   POST /api/appointments/{id}/call           call the patient on the waiting-room screen
 *   GET  /api/records                          patients this doctor has seen
 *   GET  /api/records/{id}                     a patient's full medical record
 *   GET  /api/records/{id}/prescriptions.pdf   prescription record report
 */
final class ConsultationController extends ApiController
{
    /** FR-CON-001 / 002: today's checked-in and completed patients for the logged-in doctor. */
    public function queue(): array
    {
        $rows = Appointment::doctorToday((int) Auth::doctorId());
        return [
            'waiting' => array_values(array_filter($rows, fn($r) => $r['status'] === Appointment::CHECKED_IN)),
            'done'    => array_values(array_filter($rows, fn($r) => $r['status'] === Appointment::COMPLETED)),
        ];
    }

    public function form(): array
    {
        $appt = $this->ownAppointment((int) $this->query('appointment_id'));
        if ($appt['status'] === Appointment::COMPLETED) {
            throw new HttpException(409, 'This consultation was already recorded.', 'already_completed');
        }
        if ($appt['status'] !== Appointment::CHECKED_IN) {
            throw new HttpException(409, 'This patient has not been checked in yet.', 'not_checked_in');
        }
        return [
            'appointment' => $appt,
            'patient'     => Patient::find((int) $appt['patient_id']),
            'history'     => Consultation::historyForPatient((int) $appt['patient_id']),
            'medicines'   => array_map(fn($m) => $m + ['label' => Medicine::label($m)], Medicine::active()),
        ];
    }

    /** FR-CON-003..010, 012, 013. Consultation and all prescriptions are saved in ONE transaction. */
    public function store(): array
    {
        $body = $this->body();
        $appt = $this->ownAppointment((int) ($body['appointment_id'] ?? 0));

        $v = Validator::make($body, [
            'diagnosis' => 'required|min:2|max:255',
            'notes'     => 'nullable|max:5000',
        ]);
        $errors = $v->errors();

        // Prescriptions: zero or more rows. A completely empty row is ignored;
        // a partly filled row must be completed (FR-CON-006..010).
        $rx     = [];
        $rows   = is_array($body['prescriptions'] ?? null) ? array_values($body['prescriptions']) : [];
        $active = array_column(Medicine::active(), null, 'id');
        $seen   = [];
        foreach ($rows as $i => $row) {
            $row = array_map(fn($x) => is_string($x) ? trim($x) : '', is_array($row) ? $row : []);
            $row += ['medicine_id' => '', 'dosage' => '', 'frequency' => '', 'duration' => ''];
            if ($row['medicine_id'] === '' && $row['dosage'] === '' && $row['frequency'] === '' && $row['duration'] === '') {
                continue;
            }
            $n = $i + 1;
            if (!isset($active[(int) $row['medicine_id']])) {
                $errors["rx_$i"][] = "Prescription $n: choose a medicine from the catalogue.";
            } elseif (isset($seen[(int) $row['medicine_id']])) {
                $errors["rx_$i"][] = "Prescription $n: this medicine is already listed.";
            }
            foreach (['dosage', 'frequency', 'duration'] as $k) {
                if ($row[$k] === '') {
                    $errors["rx_$i"][] = "Prescription $n: $k is required.";
                } elseif (mb_strlen($row[$k]) > 60) {
                    $errors["rx_$i"][] = "Prescription $n: $k is too long (max 60 characters).";
                }
            }
            $seen[(int) $row['medicine_id']] = true;
            $rx[] = ['medicine_id' => (int) $row['medicine_id'], 'dosage' => $row['dosage'],
                     'frequency' => $row['frequency'], 'duration' => $row['duration']];
        }
        if ($errors) {
            throw new ValidationException($errors, 'Please correct the highlighted items.');
        }

        $data = $v->validated();
        $id   = Consultation::record((int) $appt['id'], $data['diagnosis'], $data['notes'], $rx);
        if ($id === null) {
            throw new HttpException(409, 'This consultation was already saved.', 'already_completed');
        }

        $this->status(201);
        $count = count($rx);
        return [
            'id'             => $id,
            'appointment_id' => (int) $appt['id'],
            'patient_id'     => (int) $appt['patient_id'],
            'prescriptions'  => $count,
            'message'        => "Consultation saved for {$appt['patient_name']}"
                . ($count ? " with $count prescription" . ($count > 1 ? 's' : '') : ' (no prescriptions)')
                . '. The patient can now go to pay.',
        ];
    }

    /** Call a waiting patient in: shown and announced on the waiting-room display. */
    public function call(int $appointmentId): array
    {
        $appt = $this->ownAppointment($appointmentId);
        if (!Appointment::call($appointmentId, (int) Auth::doctorId())) {
            throw new HttpException(409, 'Only patients checked in today can be called.');
        }
        return ['message' => "Calling {$appt['patient_name']} to {$appt['consulting_room']} on the waiting-room screen."];
    }

    // ------------------------------------------------------------------
    // Medical records
    // ------------------------------------------------------------------

    /** Doctor: patients they have seen (role table: "views the records of patients they have seen"). */
    public function myPatients(): array
    {
        $q        = mb_substr($this->query('q'), 0, 60);
        $doctorId = (int) Auth::doctorId();
        $p        = Paginator::fromRequest(Patient::countSeenByDoctor($doctorId, $q));
        return $this->paged(Patient::seenByDoctor($doctorId, $q, $p->perPage, $p->offset), $p);
    }

    /** FR-CON-011: patient record with full consultation + prescription history. */
    public function record(int $patientId): array
    {
        $patient = $this->authorisedPatient($patientId);
        return [
            'patient'  => $patient + ['age' => Patient::age($patient['date_of_birth'])],
            'kin'      => Patient::nextOfKin($patientId),
            'history'  => Consultation::historyForPatient($patientId),
            'timeline' => PatientTimeline::build($patientId, true),
        ];
    }

    /** Report: patient prescription record (PDF) - doctor, admin. */
    public function recordPdf(int $patientId): void
    {
        $patient = $this->authorisedPatient($patientId);
        Pdf::stream('reports/prescription_record_pdf', [
            'patient'    => $patient,
            'history'    => Consultation::historyForPatient($patientId),
            'clinicName' => ClinicSetting::clinicName(),
        ], 'prescription-record_' . $patient['patient_number'] . '.pdf');
    }

    // ------------------------------------------------------------------

    private function ownAppointment(int $id): array
    {
        $appt = Appointment::find($id) ?? throw new HttpException(404, 'Appointment not found.');
        Auth::authorize((int) $appt['doctor_id'] === Auth::doctorId());
        return $appt;
    }

    /** Admin: any patient. Doctor: only patients they have seen. */
    private function authorisedPatient(int $patientId): array
    {
        $patient = Patient::find($patientId) ?? throw new HttpException(404, 'Patient not found.');
        if (Auth::hasRole(Auth::ROLE_DOCTOR)) {
            Auth::authorize(Patient::hasBeenSeenBy($patientId, (int) Auth::doctorId()));
        }
        AuditLog::record(AuditLog::RECORD_VIEWED, (int) Auth::id(), Auth::user()['username'], $patientId);
        return $patient;
    }
}
