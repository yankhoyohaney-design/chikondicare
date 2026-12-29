<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\ValidationException;
use App\Models\AuditLog;
use App\Models\Staff;

/**
 * Staff accounts (FR-ADM-001..005). Owner: Sharon.
 * Doctors' accounts are created through /api/doctors because they also need doctor details.
 *
 *   GET    /api/staff                     list, search, filters
 *   POST   /api/staff                     create (201, returns a one-time temporary password)
 *   GET    /api/staff/{id}                one account
 *   PUT    /api/staff/{id}                update details / role
 *   PATCH  /api/staff/{id}/status         {is_active: true|false}
 *   POST   /api/staff/{id}/password-reset new temporary password
 *   POST   /api/staff/{id}/unlock         clear a lockout after failed logins
 *   DELETE /api/staff/{id}                only if the account never did anything
 */
final class StaffController extends ApiController
{
    public function index(): array
    {
        $role    = $this->query('role');
        $status  = $this->query('status');
        $filters = [
            'q'      => mb_substr($this->query('q'), 0, 60),
            'role'   => in_array($role, ['admin', 'receptionist', 'attendant', 'doctor'], true) ? $role : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
        ];
        $p = Paginator::fromRequest(Staff::count($filters));
        $rows = array_map(fn($s) => $s + ['is_locked' => Staff::isLocked($s['locked_until'])],
                          Staff::search($filters, $p->perPage, $p->offset));
        return $this->paged($rows, $p, ['roles' => Staff::roles()]);
    }

    public function show(int $id): array
    {
        $s = $this->find($id);
        return [
            'staff'      => $s + ['is_locked' => Staff::isLocked($s['locked_until'])],
            'roles'      => Staff::roles(false),
            'can_delete' => !Staff::hasActivity($id) && $id !== Auth::id(),
        ];
    }

    public function roles(): array
    {
        return ['data' => Staff::roles(false)];
    }

    public function store(): array
    {
        $data = $this->validated(null);
        $temp = Staff::temporaryPassword();
        $id   = Staff::create($data, $temp);

        $this->status(201);
        return ['staff' => Staff::find($id), 'temporary_password' => $temp];
    }

    public function update(int $id): array
    {
        $s    = $this->find($id);
        $data = $this->validated($s);

        // An administrator cannot remove their own admin rights (that could lock everyone out).
        if ($id === Auth::id() && (int) $data['role_id'] !== (int) $s['role_id']) {
            throw new ValidationException(['role_id' => ['You cannot change your own role.']]);
        }
        Staff::update($id, $data);
        return ['staff' => Staff::find($id)];
    }

    /** FR-ADM-004: activate / deactivate. */
    public function setStatus(int $id): array
    {
        $s      = $this->find($id);
        $active = ($this->body()['is_active'] ?? '') === '1';
        if ($id === Auth::id() && !$active) {
            throw new HttpException(409, 'You cannot deactivate your own account.');
        }
        Staff::setActive($id, $active);
        return [
            'staff'   => Staff::find($id),
            'message' => $s['full_name'] . ($active ? ' can log in again.' : ' has been deactivated and can no longer log in.'),
        ];
    }

    /** A forgotten password: new temporary password, must be changed at next login. */
    public function resetPassword(int $id): array
    {
        $s    = $this->find($id);
        $temp = Staff::temporaryPassword();
        Staff::updatePassword($id, $temp, true);
        Staff::clearLock($id);
        return ['username' => $s['username'], 'temporary_password' => $temp];
    }

    public function unlock(int $id): array
    {
        $s = $this->find($id);
        Staff::clearLock($id);
        AuditLog::record(AuditLog::ACCOUNT_UNLOCKED, $id, $s['username']);
        return ['message' => $s['full_name'] . ' can log in again.'];
    }

    /** FR-ADM-004: delete only accounts that never did anything; otherwise deactivate. */
    public function destroy(int $id): void
    {
        $this->find($id);
        if ($id === Auth::id() || Staff::hasActivity($id)) {
            throw new HttpException(409, 'This account has activity on record, so it can only be deactivated, not deleted.');
        }
        Staff::delete($id);
        $this->status(204);
    }

    private function find(int $id): array
    {
        return Staff::find($id) ?? throw new HttpException(404, 'Staff member not found.');
    }

    private function validated(?array $existing): array
    {
        $body = $this->body();
        if (isset($body['phone'])) {
            $body['phone'] = preg_replace('/[\s\-()]/', '', (string) $body['phone']);
        }
        $id    = $existing['id'] ?? '';
        $rules = [
            'first_name' => 'required|max:60|name',
            'last_name'  => 'required|max:60|name',
            'email'      => 'nullable|email|max:120|unique:staff,email,' . $id,
            'phone'      => 'nullable|phone',
            'role_id'    => 'required|integer|exists:roles,id',
        ];
        if (!$existing) {
            $rules['username'] = 'required|username|unique:staff,username';
        }
        $data = $this->validate($rules, ['role_id' => 'Role'], $body);

        // Doctor accounts are made through /api/doctors (they need doctor details).
        if ((int) $data['role_id'] === Staff::roleId('doctor')) {
            throw new ValidationException(['role_id' => ['Create doctors from the Doctors page.']]);
        }
        if (isset($data['username'])) {
            $data['username'] = strtolower($data['username']);
        }
        return $data;
    }
}
