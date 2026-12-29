<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\AuditLog;
use App\Models\Staff;

/**
 * Authentication + session lifecycle (FR-AUTH-001..008, FR-ADM-015).
 *
 * The logged-in staff record is re-read from the database on every request,
 * so if an admin deactivates an account or changes a role it takes effect
 * immediately - not on next login.
 */
final class Auth
{
    public const ROLE_ADMIN        = 'admin';
    public const ROLE_RECEPTIONIST = 'receptionist';
    public const ROLE_ATTENDANT    = 'attendant';
    public const ROLE_DOCTOR       = 'doctor';

    private static ?array $user = null;
    private static bool $loaded = false;

    /**
     * Try to log in. Returns null on success, or an error message.
     * The same message is used for "no such user" and "wrong password" so an
     * attacker cannot discover which usernames exist.
     */
    public static function attempt(string $username, string $password): ?string
    {
        $staff   = Staff::findByUsername($username);
        $max     = (int) Config::get('security.max_failed_logins', 5);
        $minutes = (int) Config::get('security.lockout_minutes', 15);

        // Locked after too many wrong passwords: refuse even the right password until it expires.
        if ($staff && Staff::isLocked($staff['locked_until'])) {
            AuditLog::record(AuditLog::LOGIN_FAILED, (int) $staff['id'], $username);
            return self::lockedMessage($staff['locked_until']);
        }

        if (!$staff || !password_verify($password, $staff['password_hash'])) {
            AuditLog::record(AuditLog::LOGIN_FAILED, $staff['id'] ?? null, $username);
            if ($staff && Staff::registerFailedLogin((int) $staff['id'], $max, $minutes)) {
                AuditLog::record(AuditLog::ACCOUNT_LOCKED, (int) $staff['id'], $username);
                return self::lockedMessage(date('Y-m-d H:i:s', time() + $minutes * 60));
            }
            return 'Invalid username or password.';
        }

        if (!(int) $staff['is_active']) {
            AuditLog::record(AuditLog::LOGIN_FAILED, (int) $staff['id'], $username);
            return 'This account has been deactivated. Contact the administrator.';
        }

        // Upgrade the hash automatically if PHP's default algorithm changes.
        if (password_needs_rehash($staff['password_hash'], PASSWORD_DEFAULT)) {
            Staff::updatePassword((int) $staff['id'], $password, false);
        }

        Staff::clearLock((int) $staff['id']);        // a good login resets the failure count
        Session::regenerate();                       // prevent session fixation
        Session::set('auth_id', (int) $staff['id']);
        Session::set('last_activity', time());
        Staff::touchLastLogin((int) $staff['id']);
        AuditLog::record(AuditLog::LOGIN, (int) $staff['id'], $staff['username']);

        self::$user   = null;
        self::$loaded = false;
        return null;
    }

    private static function lockedMessage(string $until): string
    {
        return 'Too many failed attempts. This account is locked until ' . date('H:i', strtotime($until))
             . '. Try again then, or ask the administrator to unlock it.';
    }

    public static function logout(string $action = AuditLog::LOGOUT): void
    {
        $user = self::user();
        if ($user) {
            AuditLog::record($action, (int) $user['id'], $user['username']);
        }
        Session::destroy();
        self::$user   = null;
        self::$loaded = true;
    }

    /**
     * FR-AUTH-006: called on every request. Returns true if the session
     * just expired (caller then redirects to login with a message).
     *
     * $touch = false for automatic background requests (live page updates):
     * they must never count as "activity", otherwise a screen left open
     * would keep the session alive forever.
     */
    public static function enforceTimeout(bool $touch = true): bool
    {
        if (!Session::has('auth_id')) {
            return false;
        }
        $timeout = (int) Config::get('security.session_timeout', 900);
        $last    = (int) Session::get('last_activity', 0);

        if (time() - $last > $timeout) {
            self::logout(AuditLog::SESSION_TIMEOUT);
            return true;
        }
        if ($touch) {
            Session::set('last_activity', time());
        }
        return false;
    }

    /** The logged-in staff member (with role_code, role_name, doctor_id), or null. */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = Session::get('auth_id');
            if ($id) {
                $user = Staff::findWithRole((int) $id);
                // Deactivated while logged in -> treat as logged out.
                self::$user = ($user && (int) $user['is_active']) ? $user : null;
                if (!self::$user) {
                    Session::forget('auth_id');
                }
            }
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        return self::user() ? (int) self::user()['id'] : null;
    }

    public static function role(): ?string
    {
        return self::user()['role_code'] ?? null;
    }

    /** For doctors: their doctors.id (not staff id). Null for other roles. */
    public static function doctorId(): ?int
    {
        $id = self::user()['doctor_id'] ?? null;
        return $id === null ? null : (int) $id;
    }

    public static function hasRole(string ...$roles): bool
    {
        return in_array(self::role(), $roles, true);
    }

    public static function mustChangePassword(): bool
    {
        return (bool) (self::user()['must_change_password'] ?? false);
    }

    /** Use inside controllers for checks finer than the route (e.g. "doctor's own records"). */
    public static function authorize(bool $allowed): void
    {
        if (!$allowed) {
            throw new HttpException(403);
        }
    }
}
