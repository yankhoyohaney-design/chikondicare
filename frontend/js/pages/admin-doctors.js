/**
 * Doctors (FR-ADM-006..011): register, visiting schedules, away periods. Owner: Sharon.
 *   list -> GET /api/doctors
 *   form -> GET /api/doctors/{id}, POST /api/doctors, PUT /api/doctors/{id}, PATCH .../status,
 *           DELETE /api/doctors/{id}, POST/DELETE /api/doctors/{id}/unavailability
 */
import { api } from '../core/api.js';
import { html, render, fmtTime, today, pager, pageHead, options, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { wireList } from '../core/components.js';
import { rememberTempPassword, tempPasswordBox, activeBadge, action, resetPassword } from '../core/admin.js';

const M3 = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const dm = (s) => `${Number(s.slice(8, 10))} ${M3[Number(s.slice(5, 7)) - 1]}`;
const DURATIONS = [60, 90, 120, 180, 240, 300, 360, 480].map((m) => ({ m, l: m % 60 ? `${Math.floor(m / 60)}h ${m % 60}m` : `${m / 60} hour${m > 60 ? 's' : ''}` }));

export async function list(ctx) {
    const q = ctx.query;
    const res = await api.get('/doctors', q);
    render(ctx.el, html`
        ${pageHead('Doctors', 'Full-time and visiting doctors, rooms and schedules',
            html`<div class="d-flex flex-wrap gap-2">
                <a href="${api.fileUrl('/doctors/visiting-schedule.pdf')}" class="btn btn-outline-danger" download><i class="bi bi-file-earmark-pdf me-1"></i>Visiting schedule (PDF)</a>
                <a href="#/admin/doctors/new" class="btn btn-primary"><i class="bi bi-person-badge me-1"></i>Register doctor</a>
            </div>`)}
        <div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" id="filters">
            <div class="col-md-5"><label class="form-label small" for="q">Name or doctor number</label><input type="search" class="form-control" id="q" name="q" value="${q.q || ''}"></div>
            <div class="col-md-3"><label class="form-label small" for="type">Type</label>
                <select class="form-select" id="type" name="type">${options([{ v: 'full_time', l: 'Full-time' }, { v: 'visiting', l: 'Visiting' }], 'v', 'l', q.type, 'All')}</select></div>
            <div class="col-md-2"><label class="form-label small" for="status">Status</label>
                <select class="form-select" id="status" name="status">${options([{ v: 'active', l: 'Active' }, { v: 'inactive', l: 'Deactivated' }], 'v', 'l', q.status, 'All')}</select></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill" title="Filter"><i class="bi bi-funnel"></i></button>
                <button class="btn btn-outline-secondary" data-clear title="Clear"><i class="bi bi-x-lg"></i></button></div>
        </form></div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Doctor no.</th><th>Name</th><th>Telephone</th><th>Room</th><th>Type</th><th>Patients</th><th>Status</th><th></th></tr></thead><tbody>
            ${res.data.length ? '' : html`<tr><td colspan="8" class="text-center text-secondary py-5">No doctors match your filters.</td></tr>`}
            ${res.data.map((d) => html`<tr class="${Number(d.is_active) ? '' : 'text-secondary'}" data-hl="doctor-${d.id}">
                <td><code>${d.doctor_number}</code></td><td class="fw-medium">${d.name}</td><td>${d.phone}</td><td>${d.consulting_room}</td>
                <td>${d.employment_type === 'visiting'
                    ? html`<span class="badge text-bg-info">Visiting</span><div class="small text-secondary">Next: ${d.next_visit_date ? `${dm(d.next_visit_date)}, ${fmtTime(d.next_visit_start)} (${Math.round(d.next_visit_duration_mins / 6) / 10}h)` : '—'}</div>`
                    : html`<span class="badge text-bg-light border">Full-time</span>`}</td>
                <td>${d.patient_count}</td><td>${activeBadge(d.is_active)}</td>
                <td class="text-end"><a href="#/admin/doctors/${d.id}" class="btn btn-sm btn-outline-primary">Manage</a></td></tr>`)}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}

export async function form(ctx) {
    const id = ctx.params.id;
    const [cur, listing] = await Promise.all([id ? api.get(`/doctors/${id}`) : null, id ? null : api.get('/doctors', { per_page: 10 })]);
    const d = cur?.doctor || {};
    const type = d.employment_type || 'full_time';
    const lock = d.locked_until && d.locked_until > new Date().toISOString().slice(0, 19).replace('T', ' ') ? String(d.locked_until).slice(11, 16) : null;

    render(ctx.el, html`
        ${pageHead(html`${id ? d.name : 'Register doctor'} ${id && !Number(d.is_active) ? html`<span class="badge text-bg-secondary fs-6 align-middle">Deactivated</span>` : ''}`,
            id ? html`${d.doctor_number} · login <code>${d.username}</code>` : 'Creates the doctor record and their login account.',
            html`<a href="#/admin/doctors" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Doctors</a>`)}
        ${tempPasswordBox()}
        <div class="row g-3">
            <div class="col-xl-7"><form id="doctor-form" novalidate>
                <div class="card mb-3"><div class="card-header">Doctor details</div><div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="first_name">First name</label><input class="form-control" id="first_name" name="first_name" maxlength="60" value="${d.first_name || ''}" required></div>
                    <div class="col-md-6"><label class="form-label required" for="last_name">Surname</label><input class="form-control" id="last_name" name="last_name" maxlength="60" value="${d.last_name || ''}" required></div>
                    <div class="col-md-4"><label class="form-label required" for="doctor_number">Doctor number</label><input class="form-control" id="doctor_number" name="doctor_number" maxlength="20" value="${d.doctor_number || listing?.next_number || ''}" required></div>
                    <div class="col-md-4"><label class="form-label required" for="phone">Telephone</label><input type="tel" class="form-control" id="phone" name="phone" maxlength="16" value="${d.phone || ''}" required></div>
                    <div class="col-md-4"><label class="form-label required" for="consulting_room">Consulting room</label><input class="form-control" id="consulting_room" name="consulting_room" maxlength="20" placeholder="Room 4" value="${d.consulting_room || ''}" required></div>
                    <div class="col-md-6"><label class="form-label" for="email">Email</label><input type="email" class="form-control" id="email" name="email" maxlength="120" value="${d.email || ''}"></div>
                    ${id ? '' : html`<div class="col-md-6"><label class="form-label required" for="username">Login username</label><input class="form-control" id="username" name="username" maxlength="50" placeholder="dr.surname" required></div>`}
                    <div class="col-12"><label class="form-label required d-block">Employment type</label>
                        <div class="btn-group" role="group" data-error-for="employment_type" data-error-host>
                            <input type="radio" class="btn-check" name="employment_type" id="t-full" value="full_time" ${type === 'full_time' ? 'checked' : ''}><label class="btn btn-outline-primary" for="t-full">Full-time</label>
                            <input type="radio" class="btn-check" name="employment_type" id="t-visit" value="visiting" ${type === 'visiting' ? 'checked' : ''}><label class="btn btn-outline-primary" for="t-visit">Visiting</label>
                        </div></div>
                </div></div></div>
                <div class="card mb-3" id="visit-card" ${type === 'visiting' ? '' : 'hidden'}><div class="card-header">Visiting schedule</div><div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-5"><label class="form-label required" for="next_visit_date">Next visit date</label><input type="date" class="form-control" id="next_visit_date" name="next_visit_date" min="${today()}" value="${d.next_visit_date || ''}"></div>
                        <div class="col-md-3"><label class="form-label required" for="next_visit_start">Starts at</label><input type="time" class="form-control" id="next_visit_start" name="next_visit_start" value="${d.next_visit_start ? fmtTime(d.next_visit_start) : '09:00'}"></div>
                        <div class="col-md-4"><label class="form-label required" for="next_visit_duration_mins">Duration</label>
                            <select class="form-select" id="next_visit_duration_mins" name="next_visit_duration_mins">${options(DURATIONS, 'm', 'l', d.next_visit_duration_mins || 240)}</select></div>
                    </div><div class="form-text mt-2">Receptionists can only book this doctor inside this window.</div></div></div>
                <button class="btn btn-primary btn-lg"><i class="bi bi-check2 me-1"></i>${id ? 'Save changes' : 'Register doctor'}</button>
            </form></div>
            ${id ? html`<div class="col-xl-5">
                <div class="card mb-3"><div class="card-header"><i class="bi bi-airplane me-1"></i>Away periods</div><div class="card-body">
                    <p class="small text-secondary">On these days the doctor has no slots, and reception is offered other doctors.</p>
                    ${cur.away.length ? html`<ul class="list-group mb-3">${cur.away.map((w) => html`<li class="list-group-item d-flex justify-content-between align-items-center small">
                        <span><strong>${dm(w.date_from)}${w.date_to !== w.date_from ? ` – ${dm(w.date_to)} ${w.date_to.slice(0, 4)}` : ` ${w.date_from.slice(0, 4)}`}</strong>
                            ${w.reason ? html`<span class="text-secondary">· ${w.reason}</span>` : ''}</span>
                        <button class="btn btn-sm btn-link text-danger p-0" title="Remove" data-away-del="${w.id}"><i class="bi bi-x-circle"></i></button></li>`)}</ul>` : ''}
                    <form class="row g-2" id="away-form" novalidate>
                        <div class="col-6"><label class="form-label small" for="date_from">From</label><input type="date" class="form-control form-control-sm" id="date_from" name="date_from" min="${today()}" required></div>
                        <div class="col-6"><label class="form-label small" for="date_to">To</label><input type="date" class="form-control form-control-sm" id="date_to" name="date_to" min="${today()}" required></div>
                        <div class="col-8"><input class="form-control form-control-sm" name="reason" maxlength="255" placeholder="Reason (e.g. annual leave)" aria-label="Reason"></div>
                        <div class="col-4 d-grid"><button class="btn btn-sm btn-outline-primary">Add</button></div>
                    </form></div></div>
                <div class="card mb-3"><div class="card-header">Account</div><div class="card-body">
                    ${lock ? html`<div class="alert alert-danger d-flex gap-2 align-items-center mb-3"><i class="bi bi-lock-fill"></i>
                        <div class="flex-fill">Locked until ${lock} after too many failed logins.</div><button class="btn btn-sm btn-outline-primary" data-unlock>Unlock now</button></div>` : ''}
                    ${cur.upcoming ? html`<p class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>${cur.upcoming} upcoming booking(s).</p>` : ''}
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn ${Number(d.is_active) ? 'btn-outline-danger' : 'btn-outline-success'}" data-toggle>${Number(d.is_active) ? 'Deactivate doctor' : 'Reactivate doctor'}</button>
                        <button class="btn btn-outline-secondary" data-reset><i class="bi bi-key me-1"></i>Reset password</button>
                        ${cur.can_delete ? html`<button class="btn btn-danger" data-delete><i class="bi bi-trash me-1"></i>Remove</button>` : ''}
                    </div>
                    ${cur.can_delete ? '' : html`<div class="form-text">Doctors with patients or appointments on record can only be deactivated.</div>`}
                </div></div>
            </div>` : ''}
        </div>`);

    const f = ctx.el.querySelector('#doctor-form');
    f.querySelectorAll('input[name=employment_type]').forEach((r) => r.addEventListener('change', () => {
        ctx.el.querySelector('#visit-card').hidden = !f.querySelector('#t-visit').checked;
    }));
    f.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(f);
        await busy(f.querySelector('button.btn-lg'), async () => {
            try {
                if (id) {
                    await api.put(`/doctors/${id}`, formData(f));
                    toast('success', 'Doctor details updated.');
                    ctx.go(`/admin/doctors/${id}`);
                } else {
                    const r = await api.post('/doctors', formData(f));
                    rememberTempPassword(r.username, r.temporary_password);
                    toast('success', 'Doctor registered.');
                    ctx.go(`/admin/doctors/${r.doctor.id}`);
                }
            } catch (err) { showError(err, f); }
        });
    });
    if (!id) return;

    const again = () => ctx.go(`/admin/doctors/${id}`);
    const away = ctx.el.querySelector('#away-form');
    away.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(away);
        try {
            await api.post(`/doctors/${id}/unavailability`, formData(away));
            toast('success', 'Away period added. Bookings for those days will offer other doctors.');
            again();
        } catch (err) { showError(err, away); }
    });
    action(ctx.el, '[data-away-del]', { run: (b) => api.del(`/doctors/${id}/unavailability/${b.dataset.awayDel}`), done: () => { toast('success', 'Away period removed.'); again(); } });
    action(ctx.el, '[data-unlock]', { run: () => api.post(`/staff/${d.staff_id}/unlock`), done: again });
    action(ctx.el, '[data-toggle]', { confirmText: 'Are you sure?', run: () => api.patch(`/doctors/${id}/status`, { is_active: !Number(d.is_active) }), done: again });
    action(ctx.el, '[data-reset]', { confirmText: "Reset this doctor's password?", run: () => resetPassword(d.staff_id), done: again });
    action(ctx.el, '[data-delete]', {
        confirmText: 'Remove this doctor permanently? This cannot be undone.',
        run: () => api.del(`/doctors/${id}`),
        done: () => { toast('success', `${d.name} removed.`); ctx.go('/admin/doctors'); },
    });
}
