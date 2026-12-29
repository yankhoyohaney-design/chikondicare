/**
 * Appointments (FR-APP-011..015, FR-SRCH-002..005). Owner: Yankho.
 *   list  -> GET  /api/appointments        (a doctor only ever gets their own)
 *   show  -> GET  /api/appointments/{id}, POST /api/appointments/{id}/cancellation
 *   daily -> GET  /api/appointments/daily  (+ daily.pdf / daily.xlsx)
 */
import { api } from '../core/api.js';
import { html, render, fmtDate, fmtDateTime, fmtTime, fmtLongDate, dayName, cap, statusBadge, today, pager, pageHead,
         emptyRow, options, STATUSES, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { patientBanner, wireList } from '../core/components.js';

const plusDays = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

export async function list(ctx) {
    const isDoctor = ctx.user.role === 'doctor';
    // A doctor's list opens on today unless they filtered.
    const q = isDoctor && !('date_from' in ctx.query) && !('date_to' in ctx.query) && !ctx.query.q
        ? { ...ctx.query, date_from: today(), date_to: today() } : ctx.query;
    const [res, docs] = await Promise.all([api.get('/appointments', q), isDoctor ? null : api.get('/doctors/active')]);
    const t = today(), tm = plusDays(1);

    render(ctx.el, html`
        ${pageHead(isDoctor ? 'My appointments' : 'Appointments', isDoctor ? 'Your bookings' : 'Search, filter and manage bookings',
            ctx.user.role === 'receptionist' ? html`<a href="#/appointments/book" class="btn btn-primary"><i class="bi bi-calendar-plus me-1"></i>Book appointment</a>` : '')}
        <div class="card mb-3"><div class="card-body">
            <form class="row g-2 align-items-end" id="filters">
                <div class="col-lg-3 col-md-6"><label class="form-label small" for="q">Patient</label>
                    <input type="search" class="form-control" id="q" name="q" value="${q.q || ''}" placeholder="Patient number or name"></div>
                <div class="col-lg-2 col-md-3 col-6"><label class="form-label small" for="date_from">From</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" value="${q.date_from || ''}"></div>
                <div class="col-lg-2 col-md-3 col-6"><label class="form-label small" for="date_to">To</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" value="${q.date_to || ''}"></div>
                ${isDoctor ? '' : html`<div class="col-lg-2 col-md-4"><label class="form-label small" for="doctor_id">Doctor</label>
                    <select class="form-select" id="doctor_id" name="doctor_id">${options(docs.data, 'id', 'name', q.doctor_id, 'All doctors')}</select></div>`}
                <div class="col-lg-${isDoctor ? 2 : 1} col-md-4"><label class="form-label small" for="status">Status</label>
                    <select class="form-select" id="status" name="status">${options(Object.entries(STATUSES).map(([v, l]) => ({ v, l })), 'v', 'l', q.status, 'All')}</select></div>
                <div class="col-lg-2 col-md-4 d-flex gap-2">
                    <button class="btn btn-primary flex-fill"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <button class="btn btn-outline-secondary" data-clear title="Clear filters"><i class="bi bi-x-lg"></i></button></div>
            </form>
            <div class="mt-2 small"><span class="text-secondary me-1">Quick:</span>
                <a href="#/appointments?date_from=${t}&date_to=${t}" class="me-2 ${q.date_from === t && q.date_to === t ? 'fw-semibold' : ''}">Today</a>
                <a href="#/appointments?date_from=${tm}&date_to=${tm}" class="me-2">Tomorrow</a>
                <a href="#/appointments?date_from=${t}&date_to=${plusDays(7)}&status=booked">Next 7 days</a></div>
        </div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Time</th><th>Patient</th>${isDoctor ? '' : html`<th>Doctor</th>`}<th>Room</th><th>Status</th><th class="text-end"></th></tr></thead><tbody>
            ${res.data.length ? '' : emptyRow(7, 'No appointments match your filters.', 'calendar-x')}
            ${res.data.map((a) => html`<tr data-hl="appt-${a.id}">
                <td class="text-nowrap">${fmtDate(a.appointment_date)}</td><td class="fw-semibold">${fmtTime(a.start_time)}</td>
                <td><div class="fw-medium">${a.patient_name}</div><div class="small text-secondary">${a.patient_number}</div></td>
                ${isDoctor ? '' : html`<td>${a.doctor_name}</td>`}<td>${a.consulting_room}</td><td>${statusBadge(a.status)}</td>
                <td class="text-end"><a href="#/appointments/${a.id}" class="btn btn-sm btn-outline-primary">View</a></td></tr>`)}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'), isDoctor ? { date_from: '', date_to: '' } : {});
}

export async function show(ctx) {
    const a = await api.get(`/appointments/${ctx.params.id}`);
    const role = ctx.user.role;
    const canPrint = ['receptionist', 'admin'].includes(role) && a.status !== 'cancelled';
    const canChange = role === 'receptionist' && a.status === 'booked';
    const back = role === 'doctor' ? '#/appointments' : '#/appointments';
    const [y, m, d] = a.appointment_date.split('-').map(Number);

    render(ctx.el, html`
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
            <div><h1 class="page-title" data-hl="appt-${a.id}">Appointment ${a.ref} ${statusBadge(a.status)}</h1>
                <p class="page-subtitle">Booked ${fmtDateTime(a.booked_at)} by ${a.booked_by_name}</p></div>
            <div class="d-flex gap-2 no-print">
                <a href="${back}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
                ${canPrint ? html`<a href="${api.fileUrl(`/appointments/${a.id}/confirmation.pdf`)}" target="_blank" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                    <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print confirmation</button>` : ''}
            </div>
        </div>
        ${patientBanner(a)}
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3 ${a.status === 'cancelled' ? 'opacity-75' : ''}" data-hl="appt-${a.id}"><div class="card-body p-4"><div class="row g-4 align-items-center">
                    <div class="col-sm-4 text-center border-end">
                        <div class="text-uppercase small text-secondary fw-semibold">${dayName(a.appointment_date)}</div>
                        <div class="display-5 fw-bold lh-1 my-1">${d}</div>
                        <div class="fw-semibold">${new Date(y, m - 1, d).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })}</div>
                        <div class="fs-4 fw-bold text-primary mt-2"><i class="bi bi-clock me-1"></i>${fmtTime(a.start_time)}</div></div>
                    <div class="col-sm-8"><dl class="row mb-0">
                        <dt class="col-sm-4 text-secondary fw-normal">Patient</dt><dd class="col-sm-8 fw-semibold">${a.patient_name}</dd>
                        <dt class="col-sm-4 text-secondary fw-normal">Patient no.</dt><dd class="col-sm-8"><code class="fs-6">${a.patient_number}</code></dd>
                        <dt class="col-sm-4 text-secondary fw-normal">Doctor</dt><dd class="col-sm-8">${a.doctor_name}${a.employment_type === 'visiting' ? html` <span class="badge text-bg-info">Visiting</span>` : ''}</dd>
                        <dt class="col-sm-4 text-secondary fw-normal">Room</dt><dd class="col-sm-8">${a.consulting_room}</dd>
                        <dt class="col-sm-4 text-secondary fw-normal">Reference</dt><dd class="col-sm-8 mb-0">${a.ref}</dd>
                    </dl></div></div></div></div>
                ${a.status === 'cancelled' ? html`<div class="alert alert-danger"><div class="fw-semibold"><i class="bi bi-x-octagon me-1"></i>Cancelled on ${fmtDateTime(a.cancelled_at)} by ${a.cancelled_by_name}</div>
                    <div class="mt-1">Reason: ${a.cancel_reason}</div></div>`
                  : a.checked_in_at ? html`<div class="alert alert-info"><i class="bi bi-person-check me-1"></i>Checked in at ${fmtDateTime(a.checked_in_at)}</div>` : ''}
            </div>
            <div class="col-lg-4 no-print">${canChange ? html`
                <div class="card mb-3"><div class="card-header"><i class="bi bi-arrow-left-right me-1"></i>Reschedule</div><div class="card-body small">
                    <p class="text-secondary">Move this booking to another day, time or doctor. The patient keeps this slot until the new one is saved.</p>
                    <a href="#/appointments/book/${a.patient_id}?reschedule=${a.id}&doctor_id=${a.doctor_id}&date=${a.appointment_date < today() ? today() : a.appointment_date}" class="btn btn-outline-primary w-100"><i class="bi bi-calendar2-range me-1"></i>Reschedule</a></div></div>
                <div class="card border-danger-subtle"><div class="card-header text-danger"><i class="bi bi-calendar-x me-1"></i>Cancel appointment</div><div class="card-body">
                    <form id="cancel-form" novalidate>
                        <label for="reason" class="form-label small required">Reason given by the patient</label>
                        <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="255" required placeholder="e.g. Patient travelling, feels better..."></textarea>
                        <button class="btn btn-outline-danger w-100 mt-3"><i class="bi bi-x-circle me-1"></i>Cancel appointment</button>
                    </form></div></div>` : ''}
            </div>
        </div>`);

    const f = ctx.el.querySelector('#cancel-form');
    f?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!confirm('Cancel this appointment? The slot will be released for others.')) return;
        clearFieldErrors(f);
        await busy(f.querySelector('button'), async () => {
            try {
                await api.post(`/appointments/${a.id}/cancellation`, formData(f));
                toast('success', 'Appointment cancelled. The slot is available for booking again.');
                ctx.go(`/appointments/${a.id}`, null, { hl: `appt-${a.id}` });
            } catch (err) { showError(err, f); }
        });
    });
}

export async function daily(ctx) {
    const isDoctor = ctx.user.role === 'doctor';
    const date = ctx.query.date || today();
    const doctorId = isDoctor ? '' : (ctx.query.doctor_id || '');
    const [res, docs] = await Promise.all([
        isDoctor || doctorId ? api.get('/appointments/daily', { date, doctor_id: doctorId }) : null,
        isDoctor ? null : api.get('/doctors/active'),
    ]);
    const doctor = res?.doctor, rows = res?.data || [], counts = res?.counts || {};
    const q = { doctor_id: doctor?.id, date };

    render(ctx.el, html`
        ${pageHead('Daily appointment list', isDoctor ? 'Your patients for the day' : 'Appointments for one doctor on one day',
            doctor ? html`<div class="d-flex gap-2 no-print">
                <a href="${api.fileUrl('/appointments/daily.pdf', q)}" target="_blank" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                <a href="${api.fileUrl('/appointments/daily.xlsx', q)}" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
                <button type="button" onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Print</button></div>` : '')}
        <div class="card mb-3 no-print"><div class="card-body"><form class="row g-2 align-items-end" id="filters">
            ${isDoctor ? '' : html`<div class="col-md-5"><label class="form-label small" for="doctor_id">Doctor</label>
                <select class="form-select" id="doctor_id" name="doctor_id" required>${options(docs.data, 'id', 'name', doctorId, 'Choose a doctor…')}</select></div>`}
            <div class="col-md-4"><label class="form-label small" for="date">Date</label><input type="date" class="form-control" id="date" name="date" value="${date}"></div>
            <div class="col-md-3"><button class="btn btn-primary w-100"><i class="bi bi-list-columns me-1"></i>Show list</button></div>
        </form></div></div>
        ${!doctor ? html`<div class="card"><div class="card-body text-center text-secondary py-5"><i class="bi bi-person-badge fs-1 d-block mb-2 opacity-50"></i>Choose a doctor and date to see the list.</div></div>` : html`
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span>${doctor.name} &middot; ${doctor.consulting_room}</span>
                <span class="fw-normal text-secondary small">${fmtLongDate(date)}</span></div>
            <div class="card-body border-bottom py-2 small d-flex flex-wrap gap-3"><span>Total: <strong>${rows.length}</strong></span>
                ${Object.entries(STATUSES).map(([c, l]) => html`<span>${l}: <strong>${counts[c] || 0}</strong></span>`)}</div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>#</th><th>Time</th><th>Patient no.</th><th>Patient</th><th>Gender</th><th>Phone</th><th>Status</th></tr></thead><tbody>
                ${rows.length ? '' : html`<tr><td colspan="7" class="text-center text-secondary py-4">No appointments on this day.</td></tr>`}
                ${rows.map((r, i) => html`<tr class="${r.status === 'cancelled' ? 'text-secondary' : ''}"><td>${i + 1}</td><td class="fw-semibold">${fmtTime(r.start_time)}</td>
                    <td>${r.patient_number}</td><td><a href="#/appointments/${r.id}">${r.patient_name}</a></td><td>${cap(r.gender)}</td>
                    <td>${r.patient_phone || '—'}</td><td>${statusBadge(r.status)}</td></tr>`)}
                </tbody></table></div>
        </div>`}`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}
