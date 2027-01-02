/**
 * Patients (FR-PAT, FR-SRCH). Owner: Grace.
 *   list  -> GET  /api/patients
 *   form  -> GET  /api/patients/form-options, POST /api/patients, PUT /api/patients/{id}
 *   show  -> GET  /api/patients/{id}
 */
import { api } from '../core/api.js';
import { html, render, fmtDate, ageFrom, cap, pager, pageHead, emptyRow, options, statusBadge, today,
         formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { patientBanner, timeline, bindTabs, wireList } from '../core/components.js';

export async function list(ctx) {
    const q = ctx.query;
    const [res, docs] = await Promise.all([api.get('/patients', q), api.get('/doctors/active')]);
    const canRegister = ['attendant', 'admin'].includes(ctx.user.role);

    render(ctx.el, html`
        ${pageHead('Patients', 'Search registered patients',
            canRegister ? html`<a href="#/patients/new" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Register patient</a>` : '')}
        <div class="card mb-3"><div class="card-body">
            <form class="row g-2 align-items-end" id="filters">
                <div class="col-lg-4 col-md-6"><label class="form-label small" for="q">Patient number, name or phone</label>
                    <input type="search" class="form-control" id="q" name="q" value="${q.q || ''}" placeholder="e.g. CC-2026-000001 or Banda" autofocus></div>
                <div class="col-lg-2 col-md-6"><label class="form-label small" for="dob">Date of birth</label>
                    <input type="date" class="form-control" id="dob" name="dob" value="${q.dob || ''}" max="${today()}"></div>
                <div class="col-lg-2 col-md-4"><label class="form-label small" for="gender">Gender</label>
                    <select class="form-select" id="gender" name="gender">${options(
                        [{ v: 'male', l: 'Male' }, { v: 'female', l: 'Female' }, { v: 'other', l: 'Other' }], 'v', 'l', q.gender, 'All')}</select></div>
                <div class="col-lg-2 col-md-4"><label class="form-label small" for="doctor_id">Registered doctor</label>
                    <select class="form-select" id="doctor_id" name="doctor_id">${options(docs.data, 'id', 'name', q.doctor_id, 'All doctors')}</select></div>
                <div class="col-lg-2 col-md-4 d-flex gap-2">
                    <button class="btn btn-primary flex-fill"><i class="bi bi-search me-1"></i>Search</button>
                    <button class="btn btn-outline-secondary" data-clear title="Clear"><i class="bi bi-x-lg"></i></button>${(ctx.user.role === 'doctor' || q.doctor_id) ? html`<a href="${api.fileUrl('/patients/doctor.xlsx', ctx.user.role === 'doctor' ? {} : { doctor_id: q.doctor_id })}" class="btn btn-outline-success" title="Export Excel"><i class="bi bi-file-earmark-excel"></i></a>` : ''}
</div>
            </form>
        </div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Patient no.</th><th>Name</th><th>Date of birth</th><th>Gender</th><th>Phone</th><th>Registered doctor</th><th></th></tr></thead>
            <tbody>
            ${res.data.length ? '' : emptyRow(7, 'No patients match your search.', 'person-x')}
            ${res.data.map((p) => html`<tr data-hl="patient-${p.id}">
                <td><code>${p.patient_number}</code></td>
                <td class="fw-medium">${p.full_name}</td>
                <td class="text-nowrap">${fmtDate(p.date_of_birth)} <span class="text-secondary small">(${ageFrom(p.date_of_birth)})</span></td>
                <td>${cap(p.gender)}</td><td>${p.phone || '—'}</td><td>${p.doctor_name}</td>
                <td class="text-end"><a href="#/patients/${p.id}" class="btn btn-sm btn-outline-primary">View</a></td></tr>`)}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}

export async function show(ctx) {
    const id = ctx.params.id;
    const { patient: p, kin, appointments, timeline: tl } = await api.get(`/patients/${id}`);
    const role = ctx.user.role;
    const upcoming = appointments.filter((a) => a.status === 'booked' && a.appointment_date >= today());

    const actions = html`
        <a href="#/patients" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Patients</a>
        ${['attendant', 'admin'].includes(role) ? html`<a href="#/patients/${id}/edit" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>Edit details</a>` : ''}
        ${role === 'admin' ? html`<a href="#/records/${id}" class="btn btn-outline-primary"><i class="bi bi-clipboard2-pulse me-1"></i>Medical record</a>` : ''}
        ${role === 'receptionist' ? html`<a href="#/appointments/book/${id}" class="btn btn-primary"><i class="bi bi-calendar-plus me-1"></i>Book appointment</a>` : ''}`;

    render(ctx.el, html`
        ${patientBanner(p, actions)}
        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card mb-3"><div class="card-header">Contact &amp; registration</div><div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5 text-secondary fw-normal">Address</dt><dd class="col-7">${p.address}</dd>
                        <dt class="col-5 text-secondary fw-normal">Phone</dt><dd class="col-7">${p.phone || '—'}</dd>
                        <dt class="col-5 text-secondary fw-normal">Own doctor</dt><dd class="col-7">${p.doctor_name}</dd>
                        <dt class="col-5 text-secondary fw-normal">Registered</dt><dd class="col-7 mb-0">${fmtDate(p.created_at)} by ${p.registered_by_name}</dd>
                    </dl></div></div>
                <div class="card"><div class="card-header">Next of kin</div><div class="card-body small">
                    ${kin ? html`<div class="fw-semibold">${kin.full_name}</div><div class="text-secondary">${kin.relationship}</div>
                        <div class="mt-1"><i class="bi bi-telephone me-1"></i>${kin.phone}</div>` : html`<span class="text-secondary">None recorded.</span>`}
                </div></div>
            </div>
            <div class="col-lg-8">
                <div class="cc-tabs" role="tablist">
                    <button type="button" role="tab" aria-selected="true" aria-controls="tab-timeline"><i class="bi bi-clock-history me-1"></i>Timeline</button>
                    <button type="button" role="tab" aria-selected="false" aria-controls="tab-appointments"><i class="bi bi-calendar3 me-1"></i>Appointments</button>
                </div>
                <div class="cc-tab-panel" id="tab-timeline" role="tabpanel">${timeline(tl)}</div>
                <div class="cc-tab-panel" id="tab-appointments" role="tabpanel" hidden><div class="card">
                    <div class="card-header d-flex justify-content-between"><span>Appointments</span>
                        <span class="fw-normal small text-secondary">${upcoming.length} upcoming &middot; ${appointments.length} total</span></div>
                    <div class="table-responsive"><table class="table align-middle mb-0">
                        <thead><tr><th>Date</th><th>Time</th><th>Doctor</th><th>Status</th><th></th></tr></thead><tbody>
                        ${appointments.length ? '' : html`<tr><td colspan="5" class="text-center text-secondary py-4">No appointments yet.</td></tr>`}
                        ${appointments.map((a) => html`<tr>
                            <td class="text-nowrap">${fmtDate(a.appointment_date)}</td><td>${String(a.start_time).slice(0, 5)}</td>
                            <td>${a.doctor_name}</td><td>${statusBadge(a.status)}</td>
                            <td class="text-end">${['receptionist', 'admin'].includes(role) ? html`<a href="#/appointments/${a.id}" class="btn btn-sm btn-outline-primary">View</a>` : ''}</td></tr>`)}
                        </tbody></table></div></div></div>
            </div>
        </div>`);
    bindTabs(ctx.el);
}

export async function form(ctx) {
    const id = ctx.params.id;
    const [opts, current] = await Promise.all([
        api.get('/patients/form-options'),
        id ? api.get(`/patients/${id}`) : Promise.resolve(null),
    ]);
    const p = current?.patient || {}, kin = current?.kin || {};
    const v = (x) => x ?? '';
    const relationships = kin.relationship && !opts.relationships.includes(kin.relationship)
        ? [...opts.relationships, kin.relationship] : opts.relationships;

    render(ctx.el, html`
        ${pageHead(id ? 'Edit patient' : 'Register new patient',
            id ? `${p.full_name} · ${p.patient_number}` : 'A unique patient number is generated automatically when you save.',
            html`<a href="#${id ? '/patients/' + id : '/patients'}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>`)}
        <form id="patient-form" novalidate><div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3"><div class="card-header"><i class="bi bi-person me-2"></i>Personal details</div><div class="card-body"><div class="row g-3">
                    <div class="col-md-6"><label class="form-label required" for="first_name">First name</label>
                        <input class="form-control" id="first_name" name="first_name" maxlength="60" required value="${v(p.first_name)}" autofocus></div>
                    <div class="col-md-6"><label class="form-label required" for="last_name">Surname</label>
                        <input class="form-control" id="last_name" name="last_name" maxlength="60" required value="${v(p.last_name)}"></div>
                    <div class="col-md-6"><label class="form-label required" for="date_of_birth">Date of birth</label>
                        <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" required max="${today()}" value="${v(p.date_of_birth)}"></div>
                    <div class="col-md-6"><label class="form-label required d-block">Gender</label>
                        <div class="btn-group w-100" role="group" data-error-for="gender" data-error-host>
                            ${['female', 'male', 'other'].map((g) => html`
                                <input type="radio" class="btn-check" name="gender" id="g-${g}" value="${g}" ${p.gender === g ? 'checked' : ''}>
                                <label class="btn btn-outline-primary" for="g-${g}">${cap(g)}</label>`)}
                        </div></div>
                    <div class="col-md-8"><label class="form-label required" for="address">Residential / physical address</label>
                        <input class="form-control" id="address" name="address" maxlength="255" required placeholder="e.g. Area 25, Plot 102, Lilongwe" value="${v(p.address)}"></div>
                    <div class="col-md-4"><label class="form-label" for="phone">Phone</label>
                        <input type="tel" class="form-control" id="phone" name="phone" maxlength="16" placeholder="0888123456" value="${v(p.phone)}"></div>
                </div></div></div>
                <div class="card mb-3"><div class="card-header"><i class="bi bi-people me-2"></i>Next of kin</div><div class="card-body"><div class="row g-3">
                    <div class="col-md-5"><label class="form-label required" for="kin_name">Full name</label>
                        <input class="form-control" id="kin_name" name="kin_name" maxlength="120" required value="${v(kin.full_name)}"></div>
                    <div class="col-md-3"><label class="form-label required" for="kin_relationship">Relationship</label>
                        <select class="form-select" id="kin_relationship" name="kin_relationship" required>
                            ${options(relationships.map((r) => ({ r })), 'r', 'r', kin.relationship, 'Choose…')}</select></div>
                    <div class="col-md-4"><label class="form-label required" for="kin_phone">Phone</label>
                        <input type="tel" class="form-control" id="kin_phone" name="kin_phone" maxlength="16" required placeholder="0999123456" value="${v(kin.phone)}"></div>
                </div></div></div>
            </div>
            <div class="col-lg-4">
                <div class="card mb-3"><div class="card-header"><i class="bi bi-person-badge me-2"></i>Registered doctor</div><div class="card-body">
                    <label class="form-label required" for="registered_doctor_id">Primary doctor</label>
                    <select class="form-select" id="registered_doctor_id" name="registered_doctor_id" required>
                        ${options(opts.doctors, 'id', (d) => d.name + (d.employment_type === 'visiting' ? ' (visiting)' : ''), p.registered_doctor_id, 'Choose a doctor…')}</select>
                    <div class="form-text">The patient can still book with any available doctor.</div>
                </div></div>
                <button type="submit" class="btn btn-primary btn-lg w-100"><i class="bi bi-check2-circle me-1"></i>${id ? 'Save changes' : 'Register patient'}</button>
            </div>
        </div></form>`);

    const f = ctx.el.querySelector('#patient-form');
    f.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearFieldErrors(f);
        await busy(f.querySelector('[type=submit]'), async () => {
            try {
                if (id) {
                    await api.put(`/patients/${id}`, formData(f));
                    toast('success', 'Patient details updated.');
                    ctx.go(`/patients/${id}`, null, { hl: `patient-${id}` });
                } else {
                    const r = await api.post('/patients', formData(f));
                    toast('success', `Patient registered. Patient number: ${r.patient_number} - give this to the patient.`);
                    ctx.go(`/patients/${r.id}`, null, { hl: `patient-${r.id}` });
                }
            } catch (err) { showError(err, f); }
        });
    });
}
