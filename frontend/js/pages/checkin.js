/**
 * Patient check-in desk (FR-CHK-001..008). Owner: Grace.
 *   GET  /api/appointments/today?number=&status=
 *   POST /api/appointments/{id}/check-in
 */
import { api } from '../core/api.js';
import { html, render, fmtTime, fmtDate, statusBadge, alertBox, toast, STATUSES } from '../core/ui.js';
import { patientBanner } from '../core/components.js';

const TILES = [['booked', 'Waiting to arrive', 'hourglass-split'], ['checked_in', 'Checked in', 'person-check'],
               ['completed', 'Seen by doctor', 'clipboard2-check'], ['cancelled', 'Cancelled', 'calendar-x']];

export default async function checkin(ctx) {
    const number = (ctx.query.number || '').toUpperCase(), status = ctx.query.status || '';
    const res = await api.get('/appointments/today', { number, status });
    const total = Object.values(res.counts).reduce((a, b) => a + b, 0);

    render(ctx.el, html`
        <div class="mb-4"><h1 class="page-title">Patient check-in</h1>
            <p class="page-subtitle">${new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })} &middot; ${total} appointment${total === 1 ? '' : 's'} today</p></div>
        <div class="row g-3 mb-3">
            <div class="col-lg-5"><div class="card h-100"><div class="card-body">
                <form id="find">
                    <label for="number" class="form-label fw-semibold">Patient number</label>
                    <div class="input-group input-group-lg">
                        <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                        <input type="text" class="form-control" id="number" name="number" value="${number}" placeholder="CC-2026-000001" maxlength="20" autofocus autocomplete="off">
                        <button class="btn btn-primary">Find</button>
                    </div>
                    <div class="form-text">Ask the patient for their patient number, then verify the details before checking in.</div>
                </form>
            </div></div></div>
            <div class="col-lg-7"><div class="row g-2 h-100">${TILES.map(([code, label, icon]) => html`
                <div class="col-6 col-md-3"><a href="#/checkin?status=${code}" class="card h-100 text-decoration-none text-reset ${status === code ? 'border-primary' : ''}">
                    <div class="card-body text-center py-3"><i class="bi bi-${icon} text-primary fs-5"></i>
                        <div class="fs-4 fw-bold">${res.counts[code] || 0}</div><div class="small text-secondary">${label}</div></div></a></div>`)}
            </div></div>
        </div>
        ${res.notice ? alertBox('warning', res.notice) : ''}
        ${res.patient && res.data.length ? html`
            <div class="alert alert-info d-flex gap-2 mb-2"><i class="bi bi-shield-check"></i><div>Confirm the name and date of birth with the patient before checking in.</div></div>
            ${patientBanner(res.patient)}` : ''}
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>${number ? `Today's appointments for ${number}` : status ? `${STATUSES[status]} today` : 'All appointments today'}</span>
                ${number || status ? html`<a href="#/checkin" class="small fw-normal">Show all</a>` : ''}</div>
            <div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Room</th><th>Status</th><th class="text-end">Action</th></tr></thead><tbody>
                ${res.data.length ? '' : html`<tr><td colspan="6" class="text-center text-secondary py-5"><i class="bi bi-calendar2-x fs-3 d-block mb-2 opacity-50"></i>No appointments to show.</td></tr>`}
                ${res.data.map((a) => html`<tr data-hl="appt-${a.id}">
                    <td class="fw-semibold">${fmtTime(a.start_time)}</td>
                    <td><div class="fw-medium">${a.patient_name}</div><div class="small text-secondary">${a.patient_number} &middot; born ${fmtDate(a.date_of_birth)}</div></td>
                    <td>${a.doctor_name}</td><td>${a.consulting_room}</td>
                    <td>${statusBadge(a.status)}${a.checked_in_at ? html`<div class="small text-secondary">${String(a.checked_in_at).slice(11, 16)}</div>` : ''}</td>
                    <td class="text-end">${a.status === 'booked'
                        ? html`<button class="btn btn-sm btn-primary" data-checkin="${a.id}" data-who="${a.patient_name}" data-when="${fmtTime(a.start_time)}" data-doc="${a.doctor_name}"><i class="bi bi-person-check me-1"></i>Check in</button>`
                        : a.status === 'cancelled' ? html`<span class="small text-danger">Cannot check in</span>` : html`<span class="small text-secondary">—</span>`}</td></tr>`)}
                </tbody></table></div>
        </div>`);

    ctx.el.querySelector('#find').addEventListener('submit', (e) => {
        e.preventDefault();
        ctx.go('/checkin', { number: e.target.number.value.trim() });
    });

    ctx.el.querySelectorAll('[data-checkin]').forEach((b) => b.addEventListener('click', async () => {
        const { checkin: id, who, when, doc } = b.dataset;
        if (!confirm(`Check in ${who} for ${when} with ${doc}?`)) return;
        b.disabled = true;
        try {
            const r = await api.post(`/appointments/${id}/check-in`);
            toast('success', r.message);
            ctx.go('/checkin', null, { hl: `appt-${id}` });
        } catch (err) { toast('warning', err.message); b.disabled = false; }
    }));
}
