<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Appointment;
use App\Models\ClinicSetting;
use App\Models\Doctor;

/**
 * Works out which appointment slots a doctor has on a given date.
 *
 *  - Full-time doctors: clinic working days, clinic opening hours.
 *  - Visiting doctors: ONLY on their configured visit date, inside
 *    [visit start, visit start + duration)                (FR-APP-007)
 *  - Doctors marked unavailable (leave etc.) have no slots.
 *  - Slots holding (or overlapping) a live appointment are taken (FR-APP-008/009)
 *  - Cancelled appointments free their slot again        (FR-APP-014)
 *  - Past slots (earlier today) cannot be booked.
 */
final class SlotService
{
    private int $slotMinutes;
    private string $open;
    private string $close;
    private array $workingDays;
    private int $daysAhead;

    public function __construct()
    {
        $this->slotMinutes = max(5, (int) ClinicSetting::get('slot_minutes', '30'));
        $this->open        = ClinicSetting::get('clinic_open', '08:00');
        $this->close       = ClinicSetting::get('clinic_close', '16:30');
        $this->workingDays = array_map('intval', explode(',', ClinicSetting::get('working_days', '1,2,3,4,5')));
        $this->daysAhead   = (int) ClinicSetting::get('booking_days_ahead', '30');
    }

    public function slotMinutes(): int
    {
        return $this->slotMinutes;
    }

    public function maxDate(): string
    {
        return date('Y-m-d', strtotime("+{$this->daysAhead} days"));
    }

    /** Validate a date is bookable at all (not past, not too far ahead). Returns error or null. */
    public function dateError(string $date): ?string
    {
        if ($date < date('Y-m-d')) {
            return 'Appointments cannot be booked in the past.';
        }
        if ($date > $this->maxDate()) {
            return "Bookings can only be made up to {$this->daysAhead} days ahead.";
        }
        return null;
    }

    /**
     * Why the doctor cannot see patients that day, or null if they can.
     */
    public function unavailableReason(array $doctor, string $date): ?string
    {
        if (!(int) $doctor['is_active']) {
            return 'This doctor is no longer active.';
        }
        if ($reason = Doctor::unavailabilityOn((int) $doctor['id'], $date)) {
            return 'Away: ' . $reason;
        }
        if ($doctor['employment_type'] === 'visiting') {
            if (empty($doctor['next_visit_date'])) {
                return 'Visiting doctor - no visit scheduled.';
            }
            if ($doctor['next_visit_date'] !== $date) {
                return 'Visiting doctor - next visit is ' . date('D j M Y', strtotime($doctor['next_visit_date'])) . '.';
            }
            return null;
        }
        $weekday = (int) date('N', strtotime($date));
        if (!in_array($weekday, $this->workingDays, true)) {
            return 'The clinic is closed on ' . date('l', strtotime($date)) . 's.';
        }
        return null;
    }

    /**
     * All slots for the doctor that day: [['time' => '09:00', 'free' => true], ...]
     * Empty array if the doctor is unavailable.
     */
    public function slotsFor(array $doctor, string $date, ?int $ignoreId = null): array
    {
        if ($this->unavailableReason($doctor, $date) !== null) {
            return [];
        }

        if ($doctor['employment_type'] === 'visiting') {
            $start = substr((string) $doctor['next_visit_start'], 0, 5);
            $end   = date('H:i', strtotime("$date $start") + (int) $doctor['next_visit_duration_mins'] * 60);
        } else {
            [$start, $end] = [$this->open, $this->close];
        }

        // Start times of live appointments, in seconds. A slot counts as taken if any
        // booking starts less than one slot-length away from it, so changing the slot
        // length in Clinic settings can never create overlapping appointments.
        $taken = array_map(fn($hm) => strtotime("$date $hm"), Appointment::takenTimes((int) $doctor['id'], $date, $ignoreId));
        $len   = $this->slotMinutes * 60;
        $now   = time();
        $slots = [];

        $t   = strtotime("$date $start");
        $end = strtotime("$date $end");
        while ($t + $len <= $end) {
            $clash = false;
            foreach ($taken as $b) {
                if (abs($b - $t) < $len) {
                    $clash = true;
                    break;
                }
            }
            $slots[] = [
                'time' => date('H:i', $t),
                'free' => !$clash && $t > $now,
            ];
            $t += $len;
        }
        return $slots;
    }

    public function freeSlots(array $doctor, string $date, ?int $ignoreId = null): array
    {
        return array_values(array_filter($this->slotsFor($doctor, $date, $ignoreId), fn($s) => $s['free']));
    }

    /** Is this exact time a free slot for the doctor? (server-side re-check on submit) */
    public function isFree(array $doctor, string $date, string $time, ?int $ignoreId = null): bool
    {
        foreach ($this->slotsFor($doctor, $date, $ignoreId) as $slot) {
            if ($slot['time'] === $time) {
                return $slot['free'];
            }
        }
        return false;   // not a valid slot time at all
    }

    /**
     * FR-APP-005: other active doctors with free slots that day.
     * Returns [['doctor' => [...], 'slots' => [...]], ...]
     */
    public function alternatives(string $date, int $excludeDoctorId, ?int $ignoreId = null): array
    {
        $result = [];
        foreach (Doctor::allActive() as $doctor) {
            if ((int) $doctor['id'] === $excludeDoctorId) {
                continue;
            }
            $free = $this->freeSlots($doctor, $date, $ignoreId);
            if ($free) {
                $result[] = ['doctor' => $doctor, 'slots' => $free];
            }
        }
        return $result;
    }

    /** Next date (from $from) on which the doctor has at least one free slot, within the booking window. */
    public function nextAvailableDate(array $doctor, string $from, ?int $ignoreId = null): ?string
    {
        $d = $from;
        while ($d <= $this->maxDate()) {
            if ($this->freeSlots($doctor, $d, $ignoreId)) {
                return $d;
            }
            $d = date('Y-m-d', strtotime("$d +1 day"));
        }
        return null;
    }
}
