<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Key/value clinic settings (opening hours, slot length...). Cached per request.
 */
final class ClinicSetting extends Model
{
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (self::db()->fetchAll('SELECT setting_key, setting_value FROM clinic_settings') as $row) {
                self::$cache[$row['setting_key']] = $row['setting_value'];
            }
        }
        return self::$cache[$key] ?? $default;
    }

    /** Insert or update one setting, and refresh the cache. */
    public static function set(string $key, string $value): void
    {
        self::db()->execute(
            'INSERT INTO clinic_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$key, $value]
        );
        self::$cache = null;
    }

    public static function clinicName(): string
    {
        return self::get('clinic_name', 'ChikondiCare Community Health Centre');
    }
}
