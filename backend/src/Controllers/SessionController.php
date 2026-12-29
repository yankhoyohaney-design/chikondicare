<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\ClinicSetting;
use App\Models\Staff;

/**
 * Login session as a REST resource (FR-AUTH-001..006). Owner: Yankho.
 *
 *   GET    /api/session            who is logged in (or nobody) + the CSRF token for later requests
 *   POST   /api/session            log in {username, password}
 *   DELETE /api/session            log out
 *   PUT    /api/session/password   change password {current_password, password, password_confirmation}
 *   PUT    /api/session/theme      save light / dark / system
 */
final class SessionController extends ApiController
{
    public function show(): array
    {
        return self::state();
    }

    public function login(): array
    {
        $data  = $this->validate(['username' => 'required|max:50', 'password' => 'required|max:255']);
        $error = Auth::attempt($data['username'], (string) $this->body()['password']);
        if ($error !== null) {
            // Same message for "no such user" and "wrong password", so usernames can't be guessed.
            throw new HttpException(401, $error, 'login_failed');
        }
        return self::state();
    }

    public function logout(): void
    {
        Auth::logout();
        $this->status(204);
    }

    public function changePassword(): array
    {
        $body = $this->body();
        $this->validate([
            'current_password' => 'required',
            'password'         => 'required|password|confirmed',
        ], ['password' => 'New password']);

        $id = (int) Auth::id();
        if (!password_verify((string) $body['current_password'], (string) Staff::passwordHash($id))) {
            throw new ValidationException(['current_password' => ['Current password is incorrect.']]);
        }
        if ($body['current_password'] === $body['password']) {
            throw new ValidationException(['password' => ['New password must be different from the current one.']]);
        }

        Staff::updatePassword($id, (string) $body['password'], false);
        Session::regenerate();
        return self::state() + ['message' => 'Your password has been changed.'];
    }

    public function theme(): void
    {
        $theme = $this->body()['theme'] ?? 'system';
        if (!in_array($theme, ['system', 'light', 'dark'], true)) {
            throw new ValidationException(['theme' => ['Theme must be system, light or dark.']]);
        }
        Staff::setTheme((int) Auth::id(), $theme);
        $this->status(204);
    }

    /** What the frontend needs to start: the user (never the password hash), CSRF token, clinic name. */
    private static function state(): array
    {
        $u = Auth::user();
        return [
            'authenticated' => $u !== null,
            'user'          => $u ? [
                'id'                   => (int) $u['id'],
                'username'             => $u['username'],
                'first_name'           => $u['first_name'],
                'last_name'            => $u['last_name'],
                'role'                 => $u['role_code'],
                'role_name'            => $u['role_name'],
                'doctor_id'            => $u['doctor_id'] !== null ? (int) $u['doctor_id'] : null,
                'must_change_password' => (bool) $u['must_change_password'],
                'theme'                => $u['ui_theme'] ?? 'system',
            ] : null,
            'csrf'          => Csrf::token(),
            'clinic_name'   => ClinicSetting::clinicName(),
            'server_time'   => date('c'),
        ];
    }
}
