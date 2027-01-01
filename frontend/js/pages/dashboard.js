/**
 * Home dashboard for every role (Owner: Yankho).
 * Data: GET /api/dashboard, asked again every 5 seconds so queues stay live.
 * Only the sections whose data changed are redrawn; new rows light up and,
 * for a doctor, a chime + toast announce a newly checked-in patient.
 */
import { api } from '../core/api.js';
import { html, render, fmtTime, fmtDateTime, statusBadge, cap, ageFrom, countUp, toast, STATUSES } from '../core/ui.js';
import { every, keysIn, markNew, chime } from '../core/live.js';

const ACTIONS = {
    receptionist: html`<a href="${api.fileUrl('/doctors/visiting-schedule.pdf')}" class="btn btn-outline-danger" download><i class="bi bi-file-earmark-pdf me-1"></i>Visiting schedule (PDF)</a>
                    <a href="#/appointments/book" class="btn btn-primary"><i class="bi bi-calendar-plus me-1"></i>Book appointment</a>`,
    attendant: html`<a href="#/patients/new" class="btn btn-outline-primary"><i class="bi bi-person-plus me-1"></i>Register patient</a>
                    <a href="#/checkin" class="btn btn-primary"><i class="bi bi-person-check me-1"></i>Check in a patient</a>`,
    doctor: html`<a href="#/consultations" class="btn btn-primary"><i class="bi bi-clipboard2-pulse me-1"></i>Open my queue</a>`,
    admin: html`<a href="#/admin/staff/new" class="btn btn-outline-primary"><i class="bi bi-person-plus me-1"></i>New staff account</a>
                <a href="#/appointments/daily" class="btn btn-primary"><i class="bi bi-list-columns me-1"></i>Daily lists</a>`,
};

// ---- Sections (each is redrawn on its own when its data changes) ----

const stats = (d) => html`<div class="row g-3">${d.stats.map(([label, value, icon, link]) => html`
    <div class="col-sm-6 col-xl-3">
        <a href="#${link}" class="card h-100 text-reset">
            <div class="card-body cc-stat">
                <div class="cc-stat-icon"><i class="bi bi-${icon}"></i></div>
                <div>
                    <div class="cc-stat-value ${typeof value === 'number' ? '' : 'is-text'}" ${typeof value === 'number' ? html`data-count="${value}"` : ''}>${typeof value === 'number' ? value.toLocaleString('en-US') : value}</div>
                    <div class="cc-stat-label">${label}</div>
                </div>
            </div>
        </a>
    </div>`)}</div>`;

const receptionToday = (d) => html`<div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th>Room</th><th>Status</th><th></th></tr></thead><tbody>
    ${d.todayAppointments.length ? '' : html`<tr><td colspan="6" class="text-center text-secondary py-5"><i class="bi bi-calendar2 fs-3 d-block mb-2 opacity-50"></i>No appointments today.</td></tr>`}
    ${d.todayAppointments.map((a) => html`<tr data-hl="appt-${a.id}-${a.status}">
        <td class="fw-semibold">${fmtTime(a.start_time)}</td>
        <td>${a.patient_name} <span class="small text-secondary">${a.patient_number}</span></td>
        <td>${a.doctor_name}</td><td>${a.consulting_room}</td><td>${statusBadge(a.status)}</td>
        <td class="text-end"><a href="#/appointments/${a.id}" class="btn btn-sm btn-outline-primary">View</a></td></tr>`)}
    </tbody></table></div>`;

const attendantExpected = (d) => html`<div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Time</th><th>Patient</th><th>Doctor</th><th></th></tr></thead><tbody>
    ${d.expected.length ? '' : html`<tr><td colspan="4" class="text-center text-secondary py-5">Everyone booked for today has arrived.</td></tr>`}
    ${d.expected.map((a) => html`<tr data-hl="appt-${a.id}">
        <td class="fw-semibold">${fmtTime(a.start_time)}</td>
        <td>${a.patient_name}<div class="small text-secondary">${a.patient_number}</div></td>
        <td>${a.doctor_name}</td>
        <td class="text-end"><a href="#/checkin?number=${encodeURIComponent(a.patient_number)}" class="btn btn-sm btn-outline-primary">Verify &amp; check in</a></td></tr>`)}
    </tbody></table></div>`;

const attendantUnpaid = (d) => html`<div class="list-group list-group-flush">
    ${d.unpaid.length ? '' : html`<div class="card-body text-center text-secondary py-5">Nobody is waiting to pay.</div>`}
    ${d.unpaid.map((c) => html`<a href="#/payments/new/${c.id}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3"
        data-hl="unpaid-${c.id}" data-name="${c.patient_name}">
        <span>${c.patient_name}<span class="d-block small text-secondary">Seen by ${c.doctor_name}</span></span>
        <span class="btn btn-sm btn-primary">Take payment</span></a>`)}
    </div>`;

/** Doctor's waiting list - also used on "Today's patients". */
export const doctorWaiting = (waiting) => !waiting.length
    ? html`<div class="card-body text-center text-secondary py-5"><i class="bi bi-cup-hot fs-1 d-block mb-2 opacity-50"></i>No patients are waiting. They appear here the moment they are checked in.</div>`
    : html`<div class="list-group list-group-flush">${waiting.map((a, i) => html`
        <div class="list-group-item d-flex flex-wrap align-items-center gap-3 py-3" data-hl="appt-${a.id}" data-name="${a.patient_name}">
            <span class="badge text-bg-info fs-6">${i + 1}</span>
            <div class="flex-fill">
                <div class="fw-semibold">${a.patient_name} <span class="text-secondary fw-normal small">&middot; ${a.patient_number}</span></div>
                <div class="small text-secondary">${cap(a.gender)}, ${ageFrom(a.date_of_birth)} yrs &middot; booked ${fmtTime(a.start_time)} &middot; arrived ${fmtTime(String(a.checked_in_at).slice(11))}
                    ${a.called_at ? html`&middot; <span style="color:var(--cc-link)"><i class="bi bi-megaphone"></i> called ${fmtTime(String(a.called_at).slice(11))}</span>` : ''}</div>
            </div>
            <button class="btn btn-outline-primary" data-call="${a.id}" title="Show and announce on the waiting-room screen">
                <i class="bi bi-megaphone me-1"></i>${a.called_at ? 'Call again' : 'Call'}</button>
            <a href="#/consultations/${a.id}" class="btn btn-primary"><i class="bi bi-clipboard2-pulse me-1"></i>Start consultation</a>
        </div>`)}</div>`;

const adminStatus = (d) => {
    const counts = Object.fromEntries(d.byStatus.map((r) => [r.status, Number(r.n)]));
    const total = Object.values(counts).reduce((a, b) => a + b, 0);
    if (!total) return html`<div class="card-body"><p class="text-secondary text-center py-4 mb-0">No appointments today.</p></div>`;
    return html`<div class="card-body">${Object.keys(STATUSES).map((code) => {
        const n = counts[code] || 0, pct = Math.round(n * 100 / total);
        return html`<div class="mb-3">
            <div class="d-flex justify-content-between small mb-1"><span>${statusBadge(code)}</span><span>${n} &middot; ${pct}%</span></div>
            <div class="progress" style="height:6px;border-radius:0" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width:${pct}%;background:var(--cc-brand);transition:width .6s"></div></div></div>`;
    })}</div>`;
};

const adminActivity = (d) => html`<div class="table-responsive"><table class="table align-middle mb-0"><tbody>
    ${d.recentActivity.map((l) => html`<tr data-hl="log-${l.id}">
        <td class="small text-nowrap text-secondary">${fmtDateTime(l.created_at)}</td>
        <td>${l.staff_name || l.username_attempted}</td>
        <td class="text-end"><span class="badge text-bg-${LOG_COLOURS[l.action] || 'secondary'}">${LOG_LABELS[l.action] || l.action}</span></td></tr>`)}
    </tbody></table></div>`;

const LOG_LABELS = { login: 'Login', logout: 'Logout', login_failed: 'Failed login', session_timeout: 'Session timeout', account_locked: 'Account locked', account_unlocked: 'Account unlocked' };
const LOG_COLOURS = { login: 'success', logout: 'secondary', login_failed: 'danger', session_timeout: 'warning', account_locked: 'danger', account_unlocked: 'info' };

/** Which sections each role sees: [key, title, link, render, notify text, chime] */
const LAYOUT = {
    receptionist: [['reception', "Today's appointments", ['#/appointments/daily', 'Daily list per doctor'], receptionToday]],
    attendant: [
        ['expected', 'Expected today, not yet arrived', ['#/checkin', 'Check-in desk'], attendantExpected, null, false, 'col-xl-7'],
        ['unpaid', 'Awaiting payment', ['#/payments/pending', 'See all'], attendantUnpaid, 'is ready to pay', false, 'col-xl-5'],
    ],
    doctor: [['waiting', 'Waiting for you', ['#/consultations', 'Full queue'], (d) => doctorWaiting(d.waiting), 'has checked in', true]],
    admin: [
        ['status', "Today's appointments by status", null, adminStatus, null, false, 'col-xl-5'],
        ['activity', 'Recent sign-in activity', ['#/admin/audit-logs', 'Audit log'], adminActivity, null, false, 'col-xl-7'],
    ],
};

/** Wire the doctor's Call buttons (POST /api/appointments/{id}/call). */
export function bindCall(root, refresh) {
    root.querySelectorAll('[data-call]').forEach((b) => b.addEventListener('click', async () => {
        b.disabled = true;
        try { const r = await api.post(`/appointments/${b.dataset.call}/call`); toast('success', r.message); refresh(); }
        catch (err) { toast('warning', err.message); b.disabled = false; }
    }));
}

export default async function dashboard(ctx) {
    const { el, user } = ctx;
    const hour = new Date().getHours();
    const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const sections = LAYOUT[user.role] || [];
    let data = await api.get('/dashboard');

    const card = ([key, title, more, , , , col]) => {
        const c = html`<div class="card h-100">
            <div class="card-header d-flex justify-content-between"><span>${title}</span>
                ${key === 'activity' && data.failedLogins ? html`<span class="fw-normal small"><span class="badge text-bg-danger">${data.failedLogins} failed today</span>
                    <a href="${more[0]}" class="ms-2">${more[1]}</a></span>` : more ? html`<a href="${more[0]}" class="small fw-normal">${more[1]}</a>` : ''}</div>
            <div data-section="${key}"></div></div>`;
        return col ? html`<div class="${col}">${c}</div>` : c;
    };

    render(el, html`
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
            <div><h1 class="page-title">${greeting}, ${user.first_name}</h1>
                <p class="page-subtitle">${new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })} &middot; ${user.role_name}
                    <span class="cc-live-dot ms-2" title="This page updates itself"><span></span>Live</span></p></div>
            <div class="d-flex flex-wrap gap-2">${ACTIONS[user.role] || ''}</div>
        </div>
        <div class="mb-4" data-section="stats"></div>
        ${sections.some((s) => s[6]) ? html`<div class="row g-3">${sections.map(card)}</div>` : sections.map(card)}`);

    // Draw each section, remembering what it showed so the next refresh only redraws changes.
    const shown = {};
    const draw = (first) => {
        const all = [['stats', null, null, stats], ...sections];
        all.forEach(([key, , , fn, notify, ring]) => {
            const box = el.querySelector(`[data-section="${key}"]`);
            const out = String(fn(data));
            if (shown[key] === out) return;
            const before = keysIn(box);
            box.innerHTML = out;
            shown[key] = out;
            if (first) { if (key === 'stats') countUp(box); return; }
            if (key === 'stats') box.querySelectorAll('.cc-stat-value').forEach((v) => { v.classList.add('cc-tick'); setTimeout(() => v.classList.remove('cc-tick'), 700); });
            const added = markNew(box, before);
            const names = added.map((n) => n.dataset.name).filter(Boolean);
            if (notify && names.length) {
                toast('info', `${names.join(', ')} ${notify}.`, names.length === 1 ? 'Update' : `${names.length} updates`);
                if (ring) chime();
            }
        });
        bindCall(el, refresh);
    };

    const dot = () => el.querySelector('.cc-live-dot');
    async function refresh() {
        try { data = await api.get('/dashboard'); draw(false); dot()?.classList.remove('is-off'); }
        catch (e) { dot()?.classList.add('is-off'); }
    }

    draw(true);
    return every(5000, refresh);
}
