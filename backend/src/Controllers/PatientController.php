<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\ValidationException;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientTimeline;
use App\Reports\Excel;


/**
 * Patients REST resource (FR-PAT-001..015, FR-SRCH-001, 007, 010, 011). Owner: Grace.
 *
 *   GET  /api/patients               search + filters + pages
 *   POST /api/patients               register (201 Created, returns the new patient number)
 *   GET  /api/patients/{id}          patient, next of kin, appointments, timeline
 *   PUT  /api/patients/{id}          update details and next of kin
 *   GET  /api/patients/form-options  doctors and relationships for the form
 */
final class PatientController extends ApiController
{
    public const RELATIONSHIPS = ['Parent', 'Mother', 'Father', 'Spouse', 'Husband', 'Wife', 'Child', 'Son', 'Daughter',
                                  'Brother', 'Sister', 'Guardian', 'Relative', 'Friend', 'Other'];

    public function index(): array
    {
        $gender  = $this->query('gender');
        $filters = [
            'q'         => mb_substr($this->query('q'), 0, 60),
            'dob'       => $this->queryDate('dob'),
            'gender'    => in_array($gender, ['male', 'female', 'other'], true) ? $gender : '',
            'doctor_id' => (int) $this->query('doctor_id') ?: '',
        ];
        $p = Paginator::fromRequest(Patient::count($filters));
        return $this->paged(Patient::search($filters, $p->perPage, $p->offset), $p);
    }

    public function formOptions(): array
    {
        return ['doctors' => Doctor::allActive(), 'relationships' => self::RELATIONSHIPS];
    }

    public function show(int $id): array
    {
        $patient = Patient::find($id) ?? throw new HttpException(404, 'Patient not found.');
        AuditLog::record(AuditLog::PATIENT_VIEWED, (int) Auth::id(), Auth::user()['username'], $id);
        return [
            'patient'      => $patient + ['age' => Patient::age($patient['date_of_birth'])],
            'kin'          => Patient::nextOfKin($id),
            'appointments' => Appointment::forPatient($id),
            'timeline'     => PatientTimeline::build($id, Auth::hasRole(Auth::ROLE_ADMIN)),
        ];
    }

    public function store(): array
    {
        [$p, $kin] = $this->validated();
        [$id, $number] = Patient::register($p, $kin, (int) Auth::id());

        $this->status(201);
        return ['id' => $id, 'patient_number' => $number, 'patient' => Patient::find($id)];
    }

    public function update(int $id): array
    {
        Patient::find($id) ?? throw new HttpException(404, 'Patient not found.');
        [$p, $kin] = $this->validated();
        Patient::update($id, $p, $kin);
        return ['patient' => Patient::find($id), 'kin' => Patient::nextOfKin($id)];
    }

    /** Shared validation for register + update (FR-PAT-002..008). */
    private function validated(): array
    {
        // Normalise phone numbers before validating: "0888 123 456" -> "0888123456"
        $body = $this->body();
        foreach (['phone', 'kin_phone'] as $k) {
            if (isset($body[$k])) {
                $body[$k] = preg_replace('/[\s\-()]/', '', (string) $body[$k]);
            }
        }

        $data = $this->validate([
            'first_name'           => 'required|max:60|name',
            'last_name'            => 'required|max:60|name',
            'date_of_birth'        => 'required|date|before_or_today',
            'gender'               => 'required|in:male,female,other',
            'address'              => 'required|min:3|max:255',
            'phone'                => 'nullable|phone',
            'registered_doctor_id' => 'required|integer|exists:doctors,id',
            'kin_name'             => 'required|max:120|name',
            'kin_relationship'     => 'required|max:40',
            'kin_phone'            => 'required|phone',
        ], [
            'registered_doctor_id' => 'Registered doctor',
            'kin_name'             => 'Next of kin name',
            'kin_relationship'     => 'Relationship',
            'kin_phone'            => 'Next of kin phone',
            'address'              => 'Address',
        ], $body);

        // Extra rules the generic validator can't express
        $errors = [];
        if ($data['date_of_birth'] < date('Y-m-d', strtotime('-130 years'))) {
            $errors['date_of_birth'] = ['Date of birth is not realistic.'];
        }
        $doctor = Doctor::find((int) $data['registered_doctor_id']);
        if (!$doctor || !(int) $doctor['is_active']) {
            $errors['registered_doctor_id'] = ['Choose an active doctor.'];
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        $patient = [
            'first_name'           => self::tidyName($data['first_name']),
            'last_name'            => self::tidyName($data['last_name']),
            'date_of_birth'        => $data['date_of_birth'],
            'gender'               => $data['gender'],
            'address'              => $data['address'],
            'phone'                => $data['phone'],
            'registered_doctor_id' => (int) $data['registered_doctor_id'],
        ];
        $kin = [
            'full_name'    => self::tidyName($data['kin_name']),
            'relationship' => $data['kin_relationship'],
            'phone'        => $data['kin_phone'],
        ];
        return [$patient, $kin];
    }

    /** "  gRACE   kamanga " -> "Grace Kamanga" */
    private static function tidyName(string $name): string
    {
        $name = preg_replace('/\s+/', ' ', trim($name));
        return mb_convert_case(mb_strtolower($name), MB_CASE_TITLE, 'UTF-8');
    }

}    /** GET /api/patients/doctor.xlsx — Excel patient list per doctor (Admin or own doctor only). */
    public function doctorExcel(): void
    {
        $doctorId = Auth::hasRole(Auth::ROLE_DOCTOR)
            ? (int) Auth::doctorId()
            : (int) $this->query('doctor_id');

        $doctor = $doctorId ? Doctor::find($doctorId) : null;
        $doctor ?? throw new HttpException(404, 'Choose a doctor first.');

        $rows = Patient::forDoctor((int) $doctor['id']);

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                $r['patient_number'] ?? '',
                trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
                $r['gender'] ?? '',
                $r['date_of_birth'] ?? '',
                (string) ($r['phone'] ?? ''),
            ];
        }

        Excel::download(
            ['Patient Number', 'Name', 'Gender', 'Date of Birth', 'Phone'],
            $data,
            "doctor-patients_{$doctor['doctor_number']}.xlsx"
        );
    }

