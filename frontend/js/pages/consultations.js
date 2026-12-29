/**
 * Consultations, prescriptions and medical records (FR-CON-001..013). Owner: Isaac.
 *   queue      -> GET  /api/consultations/queue (live, every 5 s), POST /api/appointments/{id}/call
 *   form       -> GET  /api/consultations/new?appointment_id=, POST /api/consultations
 *   myPatients -> GET  /api/records
 *   record     -> GET  /api/records/{id}  (+ /prescriptions.pdf)
 */
import { api } from '../core/api.js';
import { html, render, fmtTime, fmtDate, ageFrom, pager, pageHead, options,
         formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { patientBanner, timeline, bindTabs, wireList, medLabel } from '../core/components.js';
import { every, keysIn, markNew, chime } from '../core/live.js';
import { doctorWaiting, bindCall } from './dashboard.js';

const doneTable = (done) => html`<div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Booked</th><th>Patient</th><th>Patient no.</th><th></th></tr></thead><tbody>
    ${done.length ? '' : html`<tr><td colspan="4" class="text-center text-secondary py-4">Nobody yet.</td></tr>`}
    ${done.map((a) => html`<tr data-hl="appt-${a.id}"><td>${fmtTime(a.start_time)}</td><td>${a.patient_name}</td><td>${a.patient_number}</td>
        <td class="text-end"><a href="#/records/${a.patient_id}" class="btn btn-sm btn-outline-primary">Record</a></td></tr>`)}
    </tbody></table></div>`;

/** Today's queue for the logged-in doctor - updates itself every 5 seconds. */
export async function queue(ctx) {
    let data = await api.get('/consultations/queue');
    render(ctx.el, html`
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4"><div>
            <h1 class="page-title">Today's patients</h1>
            <p class="page-subtitle">${new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                <span class="cc-live-dot ms-2" title="This page updates itself"><span></span>Live</span></p></div></div>
        <div class="card mb-4"><div class="card-header"><i class="bi bi-hourglass-split me-2"></i>Waiting (checked in)</div><div id="waiting"></div></div>
        <div class="card"><div class="card-header"><i class="bi bi-check2-circle me-2"></i>Seen today</div><div id="done"></div></div>`);

    const waitingBox = ctx.el.querySelector('#waiting'), doneBox = ctx.el.querySelector('#done');
    let shown = {};
    const draw = (first) => {
        const w = String(doctorWaiting(data.waiting)), d = String(doneTable(data.done));
        if (shown.w !== w) {
            const before = keysIn(waitingBox);
            waitingBox.innerHTML = w; shown.w = w;
            if (!first) {
                const names = markNew(waitingBox, before).map((n) => n.dataset.name).filter(Boolean);
                if (names.length) { toast('info', `${names.join(', ')} has checked in.`, 'Update'); chime(); }
            }
            bindCall(waitingBox, refresh);
        }
        if (shown.d !== d) { const before = keysIn(doneBox); doneBox.innerHTML = d; shown.d = d; if (!first) markNew(doneBox, before); }
    };
    async function refresh() {
        const dot = ctx.el.querySelector('.cc-live-dot');
        try { data = await api.get('/consultations/queue'); draw(false); dot?.classList.remove('is-off'); }
        catch (e) { dot?.classList.add('is-off'); }
    }
    draw(true);
    return every(5000, refresh);
}

const historyList = (history, compact) => !history.length
    ? html`<div class="text-center text-secondary py-4 small"><i class="bi bi-journal-x d-block fs-3 mb-1 opacity-50"></i>No previous consultations.</div>`
    : history.map((c) => html`<div class="border-start border-3 border-primary-subtle ps-3 mb-3">
        <div class="d-flex justify-content-between flex-wrap gap-1"><div class="fw-semibold">${c.diagnosis}</div>
            <div class="small text-secondary">${fmtDate(c.appointment_date)} &middot; ${c.doctor_name}</div></div>
        ${!compact && c.notes ? html`<div class="small text-secondary mt-1" style="white-space:pre-line">${c.notes}</div>` : ''}
        ${c.prescriptions.length
            ? html`<ul class="small mb-0 mt-1 ps-3">${c.prescriptions.map((r) => html`<li><strong>${medLabel(r)}</strong> — ${r.dosage}, ${r.frequency}, for ${r.duration}</li>`)}</ul>`
            : html`<div class="small text-secondary fst-italic mt-1">No medicines prescribed.</div>`}</div>`);

/** Consultation form for one checked-in appointment (ctx.params.id = appointment id). */
export async function form(ctx) {
    let res;
    try {
        res = await api.get('/consultations/new', { appointment_id: ctx.params.id });
    } catch (err) {
        if (err.code === 'already_completed' || err.code === 'not_checked_in') {
            toast(err.code === 'already_completed' ? 'info' : 'warning', err.message);
            ctx.go('/consultations', null, { replace: true });
            return;
        }
        throw err;
    }
    const { appointment: a, patient, history, medicines } = res;

    // Opening the consultation calls the patient in on the waiting-room screen (if not already called).
    if (!a.called_at) api.post(`/appointments/${a.id}/call`).catch(() => {});

    const rxRow = () => html`<div class="row g-2 mb-2 rx-row">
        <div class="col-md-4"><select class="form-select" data-k="medicine_id" aria-label="Medicine">${options(medicines, 'id', 'label', '', 'Choose medicine…')}</select></div>
        <div class="col-md-2"><input class="form-control" data-k="dosage" maxlength="60" placeholder="2 tablets" aria-label="Dosage"></div>
        <div class="col-md-3"><input class="form-control" data-k="frequency" maxlength="60" list="freq-list" placeholder="3 times a day" aria-label="Frequency"></div>
        <div class="col-md-2"><input class="form-control" data-k="duration" maxlength="60" list="dur-list" placeholder="5 days" aria-label="Duration"></div>
        <div class="col-md-1 d-grid"><button type="button" class="btn btn-outline-danger rx-remove" title="Remove"><i class="bi bi-trash"></i></button></div></div>`;

    render(ctx.el, html`
        ${patientBanner({ ...patient, patient_name: undefined },
            html`<a href="#/consultations" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Queue</a>`)}
        <div class="row g-3">
            <div class="col-xl-8"><form id="consult-form" novalidate>
                <div class="card mb-3"><div class="card-header"><i class="bi bi-clipboard2-pulse me-2"></i>Outcome
                    <span class="fw-normal small text-secondary ms-2">Booked ${fmtTime(a.start_time)}, arrived ${String(a.checked_in_at).slice(11, 16)}</span></div>
                    <div class="card-body">
                        <div class="mb-3"><label class="form-label required" for="diagnosis">Diagnosis</label>
                            <input class="form-control" id="diagnosis" name="diagnosis" maxlength="255" required autofocus placeholder="e.g. Uncomplicated malaria"></div>
                        <div><label class="form-label" for="notes">Consultation notes &amp; observations</label>
                            <textarea class="form-control" id="notes" name="notes" rows="5" maxlength="5000" placeholder="Symptoms, examination findings, vitals, advice given…"></textarea></div>
                    </div></div>
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-capsule me-2"></i>Prescriptions <span class="text-secondary fw-normal small">(optional)</span></span>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="add-rx"><i class="bi bi-plus-lg me-1"></i>Add medicine</button></div>
                    <div class="card-body">
                        <div id="rx-errors"></div>
                        <div class="row g-2 small text-secondary d-none d-md-flex mb-1"><div class="col-md-4">Medicine</div><div class="col-md-2">Dosage</div><div class="col-md-3">Frequency</div><div class="col-md-2">Duration</div></div>
                        <div id="rx-rows">${rxRow()}</div>
                        <div class="form-text">Leave the row empty if no medicine is needed.</div>
                        <datalist id="freq-list"><option>Once a day</option><option>Twice a day</option><option>3 times a day</option><option>4 times a day</option><option>Every 8 hours</option><option>At night</option><option>When needed</option></datalist>
                        <datalist id="dur-list"><option>3 days</option><option>5 days</option><option>7 days</option><option>14 days</option><option>1 month</option><option>Ongoing</option></datalist>
                    </div></div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-check2-circle me-1"></i>Save consultation</button>
                    <a href="#/consultations" class="btn btn-outline-secondary btn-lg">Cancel</a></div>
            </form></div>
            <div class="col-xl-4"><div class="card"><div class="card-header">Previous consultations &amp; prescriptions</div>
                <div class="card-body" style="max-height:520px;overflow:auto">${historyList(history, true)}</div></div></div>
        </div>`);

    const f = ctx.el.querySelector('#consult-form'), rows = ctx.el.querySelector('#rx-rows');
    ctx.el.querySelector('#add-rx').addEventListener('click', () => {
        rows.insertAdjacentHTML('beforeend', String(rxRow()));
        rows.lastElementChild.querySelector('select').focus();
    });
    rows.addEventListener('click', (e) => {
        const btn = e.target.closest('.rx-remove'); if (!btn) return;
        const row = btn.closest('.rx-row');
        if (rows.querySelectorAll('.rx-row').length > 1) row.remove(); else row.querySelectorAll('select, input').forEach((el) => { el.value = ''; });
    });

    f.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!confirm("Save this consultation? It will be added to the patient's record and cannot be edited.")) return;
        clearFieldErrors(f);
        rows.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        ctx.el.querySelector('#rx-errors').innerHTML = '';
        const prescriptions = [...rows.querySelectorAll('.rx-row')].map((r) =>
            Object.fromEntries([...r.querySelectorAll('[data-k]')].map((el) => [el.dataset.k, el.value.trim()])));
        await busy(f.querySelector('[type=submit]'), async () => {
            try {
                const r = await api.post('/consultations', { ...formData(f), appointment_id: a.id, prescriptions });
                toast('success', r.message);
                ctx.go('/consultations', null, { hl: `appt-${a.id}` });
            } catch (err) {
                if (err.status === 422) {
                    // Prescription problems (rx_0, rx_1 ...) are listed above the rows and the rows are marked.
                    const rx = Object.entries(err.errors).filter(([k]) => k.startsWith('rx_'));
                    if (rx.length) {
                        ctx.el.querySelector('#rx-errors').innerHTML = String(html`<div class="alert alert-danger py-2 small">${rx.flatMap(([, m]) => m).map((m) => html`<div>${m}</div>`)}</div>`);
                        rx.forEach(([k]) => rows.querySelectorAll('.rx-row')[Number(k.slice(3))]?.querySelectorAll('select, input').forEach((el) => el.classList.add('is-invalid')));
                    }
                    err.errors = Object.fromEntries(Object.entries(err.errors).filter(([k]) => !k.startsWith('rx_')));
                }
                showError(err, f);
            }
        });
    });
}

export async function myPatients(ctx) {
    const q = ctx.query.q || '';
    const res = await api.get('/records', ctx.query);
    render(ctx.el, html`
        ${pageHead('My patients', 'Patients you have seen, with their medical records')}
        <div class="card mb-3"><div class="card-body"><form class="d-flex gap-2" id="filters">
            <input type="search" class="form-control" name="q" value="${q}" placeholder="Patient number or name" aria-label="Search">
            <button class="btn btn-primary"><i class="bi bi-search"></i></button></form></div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Patient no.</th><th>Name</th><th>Age</th><th>Visits</th><th>Last seen</th><th></th></tr></thead><tbody>
            ${res.data.length ? '' : html`<tr><td colspan="6" class="text-center text-secondary py-5">No patients found.</td></tr>`}
            ${res.data.map((p) => html`<tr><td><code>${p.patient_number}</code></td><td class="fw-medium">${p.full_name}</td>
                <td>${ageFrom(p.date_of_birth)}</td><td>${p.visits}</td><td>${fmtDate(p.last_seen)}</td>
                <td class="text-end"><a href="#/records/${p.id}" class="btn btn-sm btn-outline-primary">Record</a></td></tr>`)}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}

export async function record(ctx) {
    const id = ctx.params.id;
    const { patient: p, kin, history, timeline: tl } = await api.get(`/records/${id}`);
    const rxCount = history.reduce((n, c) => n + c.prescriptions.length, 0);
    const back = ctx.user.role === 'doctor' ? '#/records' : `#/patients/${id}`;

    render(ctx.el, html`
        ${patientBanner(p, html`<a href="${back}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
            <a href="${api.fileUrl(`/records/${id}/prescriptions.pdf`)}" target="_blank" class="btn btn-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Prescription record (PDF)</a>`)}
        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card mb-3"><div class="card-body small"><dl class="row mb-0">
                    <dt class="col-5 text-secondary fw-normal">Address</dt><dd class="col-7">${p.address}</dd>
                    <dt class="col-5 text-secondary fw-normal">Own doctor</dt><dd class="col-7">${p.doctor_name}</dd>
                    ${kin ? html`<dt class="col-5 text-secondary fw-normal">Next of kin</dt><dd class="col-7 mb-0">${kin.full_name} (${kin.relationship}), ${kin.phone}</dd>` : ''}
                </dl></div></div>
                <div class="row g-2">
                    <div class="col-6"><div class="card"><div class="card-body text-center"><div class="fs-3 fw-bold">${history.length}</div><div class="small text-secondary">Consultations</div></div></div></div>
                    <div class="col-6"><div class="card"><div class="card-body text-center"><div class="fs-3 fw-bold">${rxCount}</div><div class="small text-secondary">Prescriptions</div></div></div></div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="cc-tabs" role="tablist">
                    <button type="button" role="tab" aria-selected="true" aria-controls="tab-timeline"><i class="bi bi-clock-history me-1"></i>Timeline</button>
                    <button type="button" role="tab" aria-selected="false" aria-controls="tab-consultations"><i class="bi bi-journal-medical me-1"></i>Consultations</button>
                </div>
                <div class="cc-tab-panel" id="tab-timeline" role="tabpanel">${timeline(tl)}</div>
                <div class="cc-tab-panel" id="tab-consultations" role="tabpanel" hidden><div class="card">
                    <div class="card-header">Consultation &amp; prescription history</div><div class="card-body">${historyList(history, false)}</div></div></div>
            </div>
        </div>`);
    bindTabs(ctx.el);
}
