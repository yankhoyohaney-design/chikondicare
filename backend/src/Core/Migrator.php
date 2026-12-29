<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Keeps an existing database in step with the code.
 *
 * The current structure version is stored in clinic_settings.schema_version.
 * On each request we compare it with the newest version below and apply any
 * missing steps once. A fresh install (bin/setup.php) already starts at the
 * latest version, so nothing runs there.
 *
 * To change the database later: add the new SQL as the next numbered entry,
 * and make the same change in database/schema.sql + the version in seed.sql.
 */
final class Migrator
{
    /** version => list of SQL statements that bring the database to that version */
    private const MIGRATIONS = [
        2 => [
            // Account lockout after repeated failed logins
            "ALTER TABLE staff ADD COLUMN failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER must_change_password",
            "ALTER TABLE staff ADD COLUMN locked_until DATETIME NULL AFTER failed_logins",
            "ALTER TABLE audit_logs MODIFY action ENUM('login','logout','login_failed','session_timeout','account_locked','account_unlocked') NOT NULL",
        ],
        3 => [
            // Each user's light / dark / follow-the-computer theme choice
            "ALTER TABLE staff ADD COLUMN ui_theme ENUM('system','light','dark') NOT NULL DEFAULT 'system' AFTER locked_until",
        ],
        4 => [
            // Waiting-room display: when the doctor called the patient in, and the secret display link
            "ALTER TABLE appointments ADD COLUMN called_at DATETIME NULL AFTER checked_in_by",
            "INSERT IGNORE INTO clinic_settings (setting_key, setting_value) VALUES ('display_key', SUBSTRING(SHA2(CONCAT(RAND(), NOW(6)), 256), 1, 24))",
        ],
        5 => [
            // Audit of access to patient records and prescriptions
            "ALTER TABLE audit_logs MODIFY action ENUM('login','logout','login_failed','session_timeout','account_locked','account_unlocked','patient_viewed','record_viewed') NOT NULL",
            "ALTER TABLE audit_logs ADD COLUMN patient_id INT UNSIGNED NULL AFTER action",
        ],
    ];

    public static function latest(): int
    {
        return max(array_keys(self::MIGRATIONS));
    }

    public static function run(): void
    {
        // First query of every request: turn the two common setup mistakes into plain instructions.
        try {
            $db = Database::getInstance();
            $current = (int) ($db->fetchValue("SELECT setting_value FROM clinic_settings WHERE setting_key = 'schema_version'") ?? 1);
        } catch (\PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? $e->getCode());
            if ($code === 2002 || $code === 2003 || str_contains($e->getMessage(), '[2002]')) {
                throw new HttpException(503, 'Cannot reach MySQL. Start MySQL in the XAMPP Control Panel, then reload this page.');
            }
            if ($code === 1049 || $code === 1146) {
                throw new HttpException(503, 'The ChikondiCare database has not been set up on this computer yet. '
                    . 'Run INSTALL.bat in the chikondicare folder (MySQL must be running), then reload this page.');
            }
            throw $e;
        }
        if ($current >= self::latest()) {
            return;   // the normal case: one cheap query
        }

        // Only one request may migrate at a time.
        if ((int) $db->fetchValue("SELECT GET_LOCK('chikondicare_migrate', 10)") !== 1) {
            return;
        }
        try {
            $current = (int) ($db->fetchValue("SELECT setting_value FROM clinic_settings WHERE setting_key = 'schema_version'") ?? 1);
            foreach (self::MIGRATIONS as $version => $statements) {
                if ($version <= $current) {
                    continue;
                }
                foreach ($statements as $sql) {
                    $db->pdo()->exec($sql);
                }
                $db->execute(
                    "INSERT INTO clinic_settings (setting_key, setting_value) VALUES ('schema_version', ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                    [(string) $version]
                );
            }
        } finally {
            $db->fetchValue("SELECT RELEASE_LOCK('chikondicare_migrate')");
        }
    }
}
