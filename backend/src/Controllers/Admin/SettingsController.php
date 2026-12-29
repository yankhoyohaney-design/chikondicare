<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\ApiController;
use App\Core\ValidationException;
use App\Models\ClinicSetting;

/**
 * Clinic settings: name, opening hours, slot length, working days, booking window,
 * and the secret key for the waiting-room screen. Owner: Sharon.
 * The appointment slot engine reads these values, so the schedule changes without touching code.
 *
 *   GET  /api/settings              current settings
 *   PUT  /api/settings              save
 *   POST /api/settings/display-key  make a new waiting-room screen key (old links stop working)
 */
final class SettingsController extends ApiController
{
    public const SLOT_OPTIONS = [10, 15, 20, 30, 45, 60];
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function show(): array
    {
        return [
            'settings' => [
                'clinic_name'        => ClinicSetting::get('clinic_name', 'ChikondiCare Community Health Centre'),
                'clinic_open'        => ClinicSetting::get('clinic_open', '08:00'),
                'clinic_close'       => ClinicSetting::get('clinic_close', '16:30'),
                'slot_minutes'       => (int) ClinicSetting::get('slot_minutes', '30'),
                'working_days'       => array_map('intval', explode(',', ClinicSetting::get('working_days', '1,2,3,4,5'))),
                'booking_days_ahead' => (int) ClinicSetting::get('booking_days_ahead', '30'),
            ],
            'display_key'  => (string) ClinicSetting::get('display_key', ''),
            'slot_options' => self::SLOT_OPTIONS,
            'days'         => self::DAYS,
            'server_ip'    => self::serverIp(),
        ];
    }

    public function update(): array
    {
        $body = $this->body();
        $data = $this->validate([
            'clinic_name'        => 'required|min:3|max:120',
            'clinic_open'        => 'required|time',
            'clinic_close'       => 'required|time',
            'slot_minutes'       => 'required|in:' . implode(',', self::SLOT_OPTIONS),
            'booking_days_ahead' => 'required|integer|min_value:1|max_value:365',
        ], [
            'clinic_open'        => 'Opening time',
            'clinic_close'       => 'Closing time',
            'slot_minutes'       => 'Slot length',
            'booking_days_ahead' => 'Booking window',
        ], $body);

        $days = array_values(array_unique(array_filter(
            array_map('intval', (array) ($body['working_days'] ?? [])),
            fn($d) => $d >= 1 && $d <= 7
        )));
        sort($days);

        $open   = substr($data['clinic_open'], 0, 5);
        $close  = substr($data['clinic_close'], 0, 5);
        $errors = [];
        if (!$days) {
            $errors['working_days'] = ['Choose at least one working day.'];
        }
        if ($close <= $open) {
            $errors['clinic_close'] = ['Closing time must be after opening time.'];
        } elseif ((strtotime($close) - strtotime($open)) / 60 < (int) $data['slot_minutes']) {
            $errors['clinic_close'] = ['Opening hours are shorter than one slot.'];
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        ClinicSetting::set('clinic_name', $data['clinic_name']);
        ClinicSetting::set('clinic_open', $open);
        ClinicSetting::set('clinic_close', $close);
        ClinicSetting::set('slot_minutes', (string) (int) $data['slot_minutes']);
        ClinicSetting::set('working_days', implode(',', $days));
        ClinicSetting::set('booking_days_ahead', (string) (int) $data['booking_days_ahead']);

        return $this->show() + ['message' => 'Clinic settings saved. New bookings use them straight away.'];
    }

    public function newDisplayKey(): array
    {
        ClinicSetting::set('display_key', bin2hex(random_bytes(12)));
        return ['display_key' => ClinicSetting::get('display_key'),
                'message'     => 'New display link created. Open it on the waiting-room screen; the old link no longer works.'];
    }

    /** This PC's address on the local network, so a TV on the same Wi-Fi can be pointed at it. */
    private static function serverIp(): ?string
    {
        $ip = gethostbyname(gethostname());
        return ($ip && !str_starts_with($ip, '127.') && filter_var($ip, FILTER_VALIDATE_IP)) ? $ip : null;
    }
}
