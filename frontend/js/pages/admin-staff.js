/**
 * Staff accounts (FR-ADM-001..005). Owner: Sharon.
 *   list -> GET /api/staff, PATCH /api/staff/{id}/status, POST /api/staff/{id}/unlock
 *   form -> GET /api/staff/{id} | /api/staff/roles, POST /api/staff, PUT /api/staff/{id},
 *           POST /api/staff/{id}/password-reset, DELETE /api/staff/{id}
 */
import { api } from '../core/api.js';
import { html, render, fmtDateTime, pager, pageHead, options, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { wireList } from '../core/components.js';
import { rememberTempPassword, tempPasswordBox, activeBadge, lockedUntil, action, resetPassword } from '../core/admin.js';

const editLink = (s) => (s.doctor_id ? `#/admin/doctors/${s.doctor_id}` : `#/admin/staff/${s.id}`);

export async function list(ctx) {
    const q = ctx.query;
    const res = await api.get('/staff', q);
    render(ctx.el, html`
        ${pageHead('Staff accounts', 'Create accounts, assign roles, deactivate access', html`
            <a href="#/admin/doctors/new" class="btn btn-outline-primary"><i class="bi bi-person-badge me-1"></i>New doctor</a>
            <a href="#/admin/staff/new" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>New staff account</a>`)}
        <div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" id="filters">
            <div class="col-md-5"><label class="form-label small" for="q">Name, username or email</label><input type="search" class="form-control" id="q" name="q" value="${q.q || ''}"></div>
            <div class="col-md-3"><label class="form-label small" for="role">Role</label>
                <select class="form-select" id="role" name="role">${options(res.roles, 'code', 'name', q.role, 'All roles')}</select></div>
            <div class="col-md-2"><label class="form-label small" for="status">Status</label>
                <select class="form-select" id="status" name="status">${options([{ v: 'active', l: 'Active' }, { v: 'inactive', l: 'Deactivated' }], 'v', 'l', q.status, 'All')}</select></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill" title="Filter"><i class="bi bi-funnel"></i></button>
                <button class="btn btn-outline-secondary" data-clear title="Clear"><i class="bi bi-x-lg"></i></button></div>
        </form></div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last login</th><th class="text-end">Actions</th></tr></thead><tbody>
            ${res.data.length ? '' : html`<tr><td colspan="6" class="text-center text-secondary py-5">No staff match your filters.</td></tr>`}
            ${res.data.map((s) => { const me = s.id === ctx.user.id, lock = lockedUntil(s); return html`
                <tr class="${Number(s.is_active) ? '' : 'text-secondary'}" data-hl="staff-${s.id}">
                    <td><div class="fw-medium">${s.full_name}${me ? html` <span class="badge text-bg-light border">You</span>` : ''}</div><div class="small text-secondary">${s.email || ''}</div></td>
                    <td><code>${s.username}</code></td><td>${s.role_name}</td>
                    <td>${activeBadge(s.is_active)}
                        ${Number(s.must_change_password) ? html`<span class="badge text-bg-warning ms-1" title="Has not set their own password yet">New password due</span>` : ''}
                        ${lock ? html`<span class="badge text-bg-danger ms-1" title="Too many failed logins"><i class="bi bi-lock-fill me-1"></i>Locked until ${lock}</span>` : ''}</td>
                    <td class="small">${s.last_login_at ? fmtDateTime(s.last_login_at) : html`<span class="text-secondary">Never</span>`}</td>
                    <td class="text-end text-nowrap"><a href="${editLink(s)}" class="btn btn-sm btn-outline-primary">Edit</a>
                        ${lock ? html`<button class="btn btn-sm btn-outline-primary" data-unlock="${s.id}"><i class="bi bi-unlock me-1"></i>Unlock</button>` : ''}
                        ${me ? '' : html`<button class="btn btn-sm ${Number(s.is_active) ? 'btn-outline-danger' : 'btn-outline-success'}" data-toggle-id="${s.id}" data-doctor="${s.doctor_id || ''}"
                            data-active="${s.is_active}" data-name="${s.full_name}">${Number(s.is_active) ? 'Deactivate' : 'Activate'}</button>`}</td></tr>`; })}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));

    const reload = (r, b) => ctx.go(ctx.path, ctx.query, { hl: `staff-${b.dataset.toggleId || b.dataset.unlock}` });
    action(ctx.el, '[data-unlock]', { run: (b) => api.post(`/staff/${b.dataset.unlock}/unlock`), done: reload });
    action(ctx.el, '[data-toggle-id]', {
        confirmText: (b) => `${Number(b.dataset.active) ? 'Deactivate' : 'Reactivate'} ${b.dataset.name}?`,
        run: (b) => api.patch(b.dataset.doctor ? `/doctors/${b.dataset.doctor}/status` : `/staff/${b.dataset.toggleId}/status`, { is_active: !Number(b.dataset.active) }),
        done: reload,
    });
}

export async function form(ctx) {
    const id = ctx.params.id;
    const [roles, cur] = await Promise.all([api.get('/staff/roles'), id ? api.get(`/staff/${id}`) : null]);
    const s = cur?.staff || {}, isMe = id === ctx.user.id;
    if (s.role_code === 'doctor' && s.doctor_id) { ctx.go(`/admin/doctors/${s.doctor_id}`, null, { replace: true }); return; }
    const lock = cur ? lockedUntil(s) : null;

    render(ctx.el, html`
        ${pageHead(id ? s.full_name : 'New staff account',
            id ? html`Username <code>${s.username}</code> · ${s.role_name}` : 'A temporary password is generated; the person sets their own at first login.',
            html`<a href="#/admin/staff" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Staff</a>`)}
        ${tempPasswordBox()}
        <div class="row g-3">
            <div class="col-lg-7"><div class="card"><div class="card-body p-4"><form id="staff-form" novalidate><div class="row g-3">
                ${id ? '' : html`<div class="col-12"><label class="form-label required" for="username">Username</label>
                    <input class="form-control" id="username" name="username" maxlength="50" required autofocus placeholder="e.g. chisomo.banda">
                    <div class="form-text">Letters, numbers, dots and underscores. Cannot be changed later.</div></div>`}
                <div class="col-md-6"><label class="form-label required" for="first_name">First name</label>
                    <input class="form-control" id="first_name" name="first_name" maxlength="60" required value="${s.first_name || ''}"></div>
                <div class="col-md-6"><label class="form-label required" for="last_name">Surname</label>
                    <input class="form-control" id="last_name" name="last_name" maxlength="60" required value="${s.last_name || ''}"></div>
                <div class="col-md-6"><label class="form-label" for="email">Email</label>
                    <input type="email" class="form-control" id="email" name="email" maxlength="120" value="${s.email || ''}"></div>
                <div class="col-md-6"><label class="form-label" for="phone">Phone</label>
                    <input type="tel" class="form-control" id="phone" name="phone" maxlength="16" value="${s.phone || ''}"></div>
                <div class="col-12"><label class="form-label required" for="role_id">Role</label>
                    <select class="form-select" id="role_id" name="role_id" required ${isMe ? 'disabled' : ''}>${options(roles.data, 'id', 'name', s.role_id, 'Choose a role…')}</select>
                    ${isMe ? html`<input type="hidden" name="role_id" value="${s.role_id}"><div class="form-text">You cannot change your own role.</div>` : ''}
                    <div class="form-text">Doctors are registered on the <a href="#/admin/doctors/new">Doctors</a> page.</div></div>
            </div><button class="btn btn-primary mt-4"><i class="bi bi-check2 me-1"></i>${id ? 'Save changes' : 'Create account'}</button></form></div></div></div>
            ${id && !isMe ? html`<div class="col-lg-5">
                <div class="card mb-3"><div class="card-header">Account status</div><div class="card-body">
                    ${lock ? html`<div class="alert alert-danger d-flex gap-2 align-items-center mb-3"><i class="bi bi-lock-fill"></i>
                        <div class="flex-fill">Locked until ${lock} after too many failed logins.</div>
                        <button class="btn btn-sm btn-outline-primary" data-unlock>Unlock now</button></div>` : ''}
                    <p class="small mb-3">This account is <strong>${Number(s.is_active) ? 'active' : 'deactivated'}</strong>${Number(s.is_active) ? '.' : ' and cannot log in.'}</p>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn ${Number(s.is_active) ? 'btn-outline-danger' : 'btn-outline-success'}" data-toggle>${Number(s.is_active) ? 'Deactivate' : 'Reactivate'}</button>
                        <button class="btn btn-outline-secondary" data-reset><i class="bi bi-key me-1"></i>Reset password</button></div>
                </div></div>
                ${cur.can_delete ? html`<div class="card border-danger-subtle"><div class="card-body small">This account has no activity on record, so it can be deleted permanently.
                    <div class="mt-2"><button class="btn btn-sm btn-danger" data-delete><i class="bi bi-trash me-1"></i>Delete account</button></div></div></div>` : ''}
            </div>` : ''}
        </div>`);

    const f = ctx.el.querySelector('#staff-form');
    f.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(f);
        await busy(f.querySelector('button'), async () => {
            try {
                if (id) {
                    await api.put(`/staff/${id}`, formData(f));
                    toast('success', 'Staff account updated.');
                    ctx.go('/admin/staff', null, { hl: `staff-${id}` });
                } else {
                    const r = await api.post('/staff', formData(f));
                    rememberTempPassword(r.staff.username, r.temporary_password);
                    toast('success', 'Staff account created.');
                    ctx.go(`/admin/staff/${r.staff.id}`);
                }
            } catch (err) { showError(err, f); }
        });
    });
    if (!id || isMe) return;
    const again = () => ctx.go(`/admin/staff/${id}`);
    action(ctx.el, '[data-unlock]', { run: () => api.post(`/staff/${id}/unlock`), done: again });
    action(ctx.el, '[data-toggle]', { confirmText: 'Are you sure?', run: () => api.patch(`/staff/${id}/status`, { is_active: !Number(s.is_active) }), done: again });
    action(ctx.el, '[data-reset]', { confirmText: 'Reset this password? The current one will stop working.', run: () => resetPassword(id), done: again });
    action(ctx.el, '[data-delete]', {
        confirmText: 'Delete this account permanently? This cannot be undone.',
        run: () => api.del(`/staff/${id}`),
        done: () => { toast('success', `Account for ${s.full_name} deleted.`); ctx.go('/admin/staff'); },
    });
}
