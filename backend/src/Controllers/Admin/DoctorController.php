<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\ApiController;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\ValidationException;
use App\Models\ClinicSetting;
use App\Models\Doctor;
use App\Models\Staff;
use App\Reports\Pdf;

/**
 * Doctors (FR-ADM-006..011), including visiting-doctor schedules and away periods. Owner: Sharon.
 *
 *   GET    /api/doctors                    list (admin) - ?active=1 gives the short list any staff can use
 *   POST   /api/doctors                    register a doctor + login (201, temporary password)
 *   GET    /api/doctors/{id}               doctor, away periods, upcoming bookings
 *   PUT    /api/doctors/{id}               update
 *   PATCH  /api/doctors/{id}/status        {is_active}
 *   DELETE /api/doctors/{id}               only if the doctor has no records
 *   POST   /api/doctors/{id}/unavailability            add an away period
 *   DELETE /api/doctors/{id}/unavailability/{away_id}  remove it
 */
final class DoctorController extends ApiController
{
    public function index(): array
    {
        $type    = $this->query('type');
        $status  = $this->query('status');
        $filters = [
            'q'      => mb_substr($this->query('q'), 0, 60),
            'type'   => in_array($type, ['full_time', 'visiting'], true) ? $type : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
        ];
        $p = Paginator::fromRequest(Doctor::count($filters));
        return $this->paged(Doctor::search($filters, $p->perPage, $p->offset), $p, ['next_number' => Doctor::nextNumber()]);
    }

    /** Active doctors for drop-downs (booking, patient form, filters) - any logged-in staff. */
    public function active(): array
    {
        return ['data' => Doctor::allActive()];
    }

    /** GET /api/doctors/visiting-schedule.pdf - downloads the visiting doctor schedule. */
    public function visitingSchedulePdf(): void
    {
        Pdf::stream('reports/visiting_doctors_pdf', [
            'doctors'    => Doctor::visitingSchedule(),
            'clinicName' => ClinicSetting::clinicName(),
        ], 'visiting-doctor-schedule_' . date('Y-m-d') . '.pdf', 'portrait', true);
    }

    public function show(int $id): array
    {
        return [
            'doctor'     => $this->find($id),
            'away'       => Doctor::unavailability($id),
            'upcoming'   => Doctor::upcomingAppointments($id),
            'can_delete' => !Doctor::hasRecords($id),
        ];
    }

    public function store(): array
    {
        [$staff, $doc, $visit] = $this->validated(null);
        $temp = Staff::temporaryPassword();
        $id   = Doctor::create($staff, $doc, $visit, $temp);

        $this->status(201);
        return ['doctor' => Doctor::find($id), 'username' => $staff['username'], 'temporary_password' => $temp];
    }

    public function update(int $id): array
    {
        $d = $this->find($id);
        [$staff, $doc, $visit] = $this->validated($d);
        Doctor::update($id, (int) $d['staff_id'], $staff, $doc, $visit);
        return ['doctor' => Doctor::find($id)];
    }

    public function setStatus(int $id): array
    {
        $d      = $this->find($id);
        $active = ($this->body()['is_active'] ?? '') === '1';
        Doctor::setActive($id, (int) $d['staff_id'], $active);

        $msg = $d['name'] . ($active ? ' is active again.' : ' has been deactivated and can no longer be booked or log in.');
        if (!$active && ($n = Doctor::upcomingAppointments($id))) {
            $msg .= " Note: $n upcoming booking(s) remain - ask reception to rebook them.";
        }
        return ['doctor' => Doctor::find($id), 'message' => $msg];
    }

    public function destroy(int $id): void
    {
        $d = $this->find($id);
        if (Doctor::hasRecords($id)) {
            throw new HttpException(409, 'This doctor has patients or appointments on record, so they can only be deactivated.');
        }
        Doctor::delete($id, (int) $d['staff_id']);
        $this->status(204);
    }

    public function addAway(int $id): array
    {
        $this->find($id);
        $data = $this->validate([
            'date_from' => 'required|date|after_or_today',
            'date_to'   => 'required|date',
            'reason'    => 'nullable|max:255',
        ], ['date_from' => 'From', 'date_to' => 'To']);
        if ($data['date_to'] < $data['date_from']) {
            throw new ValidationException(['date_to' => ['"To" must be on or after "From".']]);
        }
        Doctor::addUnavailability($id, $data['date_from'], $data['date_to'], $data['reason']);

        $this->status(201);
        return ['away' => Doctor::unavailability($id)];
    }

    public function deleteAway(int $id, int $awayId): void
    {
        $this->find($id);
        Doctor::deleteUnavailability($id, $awayId);
        $this->status(204);
    }

    private function find(int $id): array
    {
        return Doctor::find($id) ?? throw new HttpException(404, 'Doctor not found.');
    }

    /** @return array{0: array, 1: array, 2: ?array} [staff fields, doctor fields, visiting schedule] */
    private function validated(?array $existing): array
    {
        $body = $this->body();
        if (isset($body['phone'])) {
            $body['phone'] = preg_replace('/[\s\-()]/', '', (string) $body['phone']);
        }
        $staffId = $existing['staff_id'] ?? '';
        $docId   = $existing['id'] ?? '';
        $rules   = [
            'first_name'      => 'required|max:60|name',
            'last_name'       => 'required|max:60|name',
            'phone'           => 'required|phone',
            'email'           => 'nullable|email|max:120|unique:staff,email,' . $staffId,
            'doctor_number'   => 'required|max:20|regex:/^[A-Za-z0-9\-]+$/|unique:doctors,doctor_number,' . $docId,
            'consulting_room' => 'required|max:20',
            'employment_type' => 'required|in:full_time,visiting',
        ];
        if (!$existing) {
            $rules['username'] = 'required|username|unique:staff,username';
        }
        // FR-ADM-008: visiting doctors must have their next visit date, start and duration
        if (($body['employment_type'] ?? '') === 'visiting') {
            $rules += [
                'next_visit_date'          => 'required|date|after_or_today',
                'next_visit_start'         => 'required|time',
                'next_visit_duration_mins' => 'required|integer|min_value:30|max_value:720',
            ];
        }
        $data = $this->validate($rules, [
            'phone'                    => 'Telephone number',
            'doctor_number'            => 'Doctor number',
            'consulting_room'          => 'Consulting room',
            'employment_type'          => 'Employment type',
            'next_visit_date'          => 'Next visit date',
            'next_visit_start'         => 'Visit start time',
            'next_visit_duration_mins' => 'Visit duration',
        ], $body);

        $visit = null;
        if ($data['employment_type'] === 'visiting') {
            $visit = [
                'next_visit_date'          => $data['next_visit_date'],
                'next_visit_start'         => substr($data['next_visit_start'], 0, 5),
                'next_visit_duration_mins' => $data['next_visit_duration_mins'],
            ];
        }
        $staff = [
            'first_name' => $data['first_name'],
            'last_name'  => $data['last_name'],
            'phone'      => $data['phone'],
            'email'      => $data['email'],
            'username'   => isset($data['username']) ? strtolower($data['username']) : null,
        ];
        $doc = [
            'doctor_number'   => strtoupper($data['doctor_number']),
            'consulting_room' => $data['consulting_room'],
            'employment_type' => $data['employment_type'],
        ];
        return [$staff, $doc, $visit];
    }
}
