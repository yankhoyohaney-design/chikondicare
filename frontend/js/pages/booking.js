/**
 * Booking and rescheduling (FR-APP-001..010). Owner: Yankho.
 *   find  -> GET  /api/appointments/patient-lookup   (step 1: find the patient)
 *   slots -> GET  /api/appointments/availability     (step 2: doctor, date, free slots)
 *            POST /api/appointments                  (book)
 *            POST /api/appointments/{id}/reschedule  (move an existing booking)
 */
import { api } from '../core/api.js';
import { html, render, fmtDate, fmtTime, ageFrom, cap, today, alertBox, toast, busy } from '../core/ui.js';
import { patientBanner } from '../core/components.js';

const D3 = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], M3 = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const short = (s) => { const [y, m, d] = s.split('-').map(Number); const dt = new Date(y, m - 1, d); return `${D3[dt.getDay()]} ${d} ${M3[m - 1]}`; };
const long = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); };
const shift = (s, n) => { const [y, m, d] = s.split('-').map(Number); const dt = new Date(y, m - 1, d + n); return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`; };

export async function find(ctx) {
    const { number = '', dob = '', name = '' } = ctx.query;
    const searched = 'number' in ctx.query || 'dob' in ctx.query || 'name' in ctx.query;
    let patients = [], error = null;
    if (searched) {
        try {
            patients = (await api.get('/appointments/patient-lookup', { number, dob, name })).data;
            // Exact patient-number hit -> straight to choosing a slot.
            if (number && patients.length === 1) { ctx.go(`/appointments/book/${patients[0].id}`, null, { replace: true }); return; }
        } catch (err) { if (err.status !== 422) throw err; error = err.message; }
    }

    render(ctx.el, html`
        <div class="mb-4"><h1 class="page-title">Book appointment</h1><p class="page-subtitle">Step 1 of 2 &middot; Find the patient</p></div>
        <div class="row g-3">
            <div class="col-lg-5"><div class="card h-100"><div class="card-header"><i class="bi bi-search me-2"></i>Patient lookup</div><div class="card-body">
                <form id="lookup" novalidate>
                    <div class="mb-3"><label for="number" class="form-label">Patient number</label>
                        <input type="text" class="form-control form-control-lg" id="number" name="number" value="${number}" placeholder="e.g. CC-2026-000001" maxlength="20" autofocus>
                        <div class="form-text">Ask the patient for the number on their card.</div></div>
                    <div class="d-flex align-items-center gap-2 text-secondary small my-3"><hr class="flex-fill my-0"> OR <hr class="flex-fill my-0"></div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6"><label for="dob" class="form-label">Date of birth</label>
                            <input type="date" class="form-control" id="dob" name="dob" value="${dob}" max="${today()}"></div>
                        <div class="col-sm-6"><label for="name" class="form-label">Name <span class="text-secondary fw-normal">(optional)</span></label>
                            <input type="text" class="form-control" id="name" name="name" value="${name}" maxlength="60" placeholder="First or last name"></div>
                    </div>
                    <button class="btn btn-primary w-100"><i class="bi bi-search me-1"></i>Find patient</button>
                </form></div></div></div>
            <div class="col-lg-7"><div class="card h-100"><div class="card-header">Results</div>
                ${error ? html`<div class="card-body">${alertBox('warning', error)}</div>`
                : !searched ? html`<div class="card-body text-center text-secondary py-5"><i class="bi bi-person-vcard fs-1 d-block mb-2 opacity-50"></i>Search by patient number, or by date of birth.</div>`
                : !patients.length ? html`<div class="card-body text-center text-secondary py-5"><i class="bi bi-person-x fs-1 d-block mb-2 opacity-50"></i>No registered patient matches those details.<br>
                    <span class="small">New patients must first be registered by a health care attendant.</span></div>`
                : html`<div class="list-group list-group-flush">${patients.map((p) => html`
                    <a href="#/appointments/book/${p.id}" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
                        <span class="cc-avatar">${p.first_name[0]}${p.last_name[0]}</span>
                        <div class="flex-fill"><div class="fw-semibold">${p.full_name}</div>
                            <div class="small text-secondary">${p.patient_number} &middot; ${fmtDate(p.date_of_birth)} (${ageFrom(p.date_of_birth)} yrs) &middot; ${cap(p.gender)}</div>
                            <div class="small text-secondary">Registered doctor: ${p.doctor_name}</div></div>
                        <span class="btn btn-sm btn-primary">Select <i class="bi bi-arrow-right"></i></span></a>`)}</div>`}
            </div></div>
        </div>`);

    ctx.el.querySelector('#lookup').addEventListener('submit', (e) => {
        e.preventDefault();
        const f = e.target;
        ctx.go('/appointments/book', { number: f.number.value.trim(), dob: f.dob.value, name: f.name.value.trim(), searched: 1 });
    });
}

/** A grid of time buttons for one doctor; the Book button lights up once a time is picked. */
const slotForm = (id, doctor, date, slots, moving) => html`
    <form class="slot-form" data-doctor="${doctor.id}" data-date="${date}" id="${id}">
        <div class="cc-slot-grid">${slots.map((s, i) => html`
            <input type="radio" class="btn-check" name="start_time" id="${id}-s${i}" value="${s.time}" ${s.free ? '' : 'disabled'} required>
            <label class="btn cc-slot ${s.free ? 'btn-outline-primary' : 'btn-light text-decoration-line-through'}" for="${id}-s${i}" title="${s.free ? 'Available' : 'Taken or past'}">${s.time}</label>`)}
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
            <button type="submit" class="btn btn-primary" disabled><i class="bi bi-check2-circle me-1"></i><span class="slot-label">Select a time</span></button>
            <span class="small text-secondary">with ${doctor.name} &middot; ${short(date)} ${date.slice(0, 4)}</span>
        </div>
    </form>`;

export async function slots(ctx) {
    const patientId = ctx.params.id, q = ctx.query;
    let av;
    try {
        av = await api.get('/appointments/availability', { patient_id: patientId, doctor_id: q.doctor_id, date: q.date, reschedule: q.reschedule, others: q.others });
    } catch (err) {
        if (err.status === 409) { toast('warning', err.message); ctx.go(`/appointments/book/${patientId}`, null, { replace: true }); return; }
        throw err;
    }
    const docs = (await api.get('/doctors/active')).data;
    const { patient, doctor, own_doctor: own, date, moving } = av;
    const keep = moving ? { reschedule: moving.id } : {};
    const here = (extra) => ctx.link(`/appointments/book/${patientId}`, { doctor_id: doctor.id, date, ...keep, ...extra });
    const prev = shift(date, -1), next = shift(date, 1);

    render(ctx.el, html`
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
            <div><h1 class="page-title">${moving ? 'Reschedule appointment' : 'Book appointment'}</h1>
                <p class="page-subtitle">${moving ? 'Choose the new doctor, date and time' : html`Step 2 of 2 &middot; Choose a doctor and time`}</p></div>
            <a href="#/appointments/book" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Different patient</a>
        </div>
        ${patientBanner(patient)}
        ${moving ? html`<div class="alert alert-info d-flex gap-2"><i class="bi bi-arrow-left-right"></i><div>
            <strong>Moving appointment ${moving.ref}</strong> currently ${short(moving.appointment_date)} ${moving.appointment_date.slice(0, 4)} at ${fmtTime(moving.start_time)} with ${moving.doctor_name}.
            Pick the new time below. The old booking is only cancelled once the new one is saved.
            <a href="#/appointments/${moving.id}" class="alert-link ms-1">Keep it as it is</a></div></div>` : ''}
        <div class="row g-3">
            <div class="col-xl-9 col-lg-8">
                <div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" id="slot-filter">
                    <div class="col-md-5"><label class="form-label small" for="doctor_id">Doctor</label>
                        <select class="form-select" id="doctor_id" name="doctor_id">${docs.map((d) => html`
                            <option value="${d.id}" ${d.id === doctor.id ? 'selected' : ''}>${d.name}${d.id === own.id ? ' — own doctor' : ''}${d.employment_type === 'visiting' ? ' (visiting)' : ''}</option>`)}</select></div>
                    <div class="col-md-4"><label class="form-label small" for="date">Date</label>
                        <div class="input-group">
                            <a class="btn btn-outline-secondary ${prev < av.min_date ? 'disabled' : ''}" href="${here({ date: prev })}" aria-label="Previous day"><i class="bi bi-chevron-left"></i></a>
                            <input type="date" class="form-control" id="date" name="date" value="${date}" min="${av.min_date}" max="${av.max_date}">
                            <a class="btn btn-outline-secondary ${next > av.max_date ? 'disabled' : ''}" href="${here({ date: next })}" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>
                        </div></div>
                </form></div></div>
                <div class="card mb-3">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span><i class="bi bi-calendar3 me-2"></i>${doctor.name}
                            ${doctor.id === own.id ? html`<span class="badge text-bg-light border ms-1">Own doctor</span>` : ''}
                            ${doctor.employment_type === 'visiting' ? html`<span class="badge text-bg-info ms-1">Visiting</span>` : ''}</span>
                        <span class="small text-secondary fw-normal">${long(date)} &middot; ${doctor.consulting_room} &middot; ${av.slot_minutes}-min slots</span></div>
                    <div class="card-body">
                        ${av.unavailable ? html`<div class="alert alert-warning d-flex gap-2 mb-0"><i class="bi bi-calendar-x"></i><div>
                                <strong>${doctor.name} is not available on this date.</strong><div>${av.unavailable}</div>
                                ${av.next_date ? html`<a class="alert-link" href="${here({ date: av.next_date })}">Next available: ${short(av.next_date)} &rarr;</a>` : ''}</div></div>`
                        : html`${!av.has_free ? html`<div class="alert alert-warning mb-3"><i class="bi bi-hourglass-bottom me-1"></i><strong>Fully booked</strong> on this date.
                                ${av.next_date ? html`<a class="alert-link" href="${here({ date: av.next_date })}">Next available: ${short(av.next_date)} &rarr;</a>` : ''}</div>` : ''}
                            ${slotForm('slots-own', doctor, date, av.slots, moving)}
                            ${av.has_free && !av.show_others ? html`<div class="mt-3 pt-3 border-top small">
                                <a href="${here({ others: 1 })}"><i class="bi bi-people me-1"></i>Show other doctors available this day</a></div>` : ''}`}
                    </div></div>
                ${av.show_others ? html`
                    <h2 class="h6 fw-bold mt-4 mb-2"><i class="bi bi-people me-1"></i>Other doctors available on ${short(date)}</h2>
                    ${av.alternatives.length ? '' : html`<div class="card"><div class="card-body text-secondary">No other doctor has free slots on this date. Try another day.</div></div>`}
                    ${av.alternatives.map((alt, i) => html`<div class="card mb-3">
                        <div class="card-header d-flex justify-content-between"><span>${alt.doctor.name}${alt.doctor.employment_type === 'visiting' ? html`<span class="badge text-bg-info ms-1">Visiting</span>` : ''}</span>
                            <span class="small text-secondary fw-normal">${alt.doctor.consulting_room} &middot; ${alt.slots.length} free</span></div>
                        <div class="card-body">${slotForm('alt' + i, alt.doctor, date, alt.slots, moving)}</div></div>`)}` : ''}
            </div>
            <div class="col-xl-3 col-lg-4">
                <div class="card mb-3"><div class="card-header small">Already booked</div>
                    ${av.upcoming.length ? html`<ul class="list-group list-group-flush small">${av.upcoming.map((u) => html`<li class="list-group-item">
                        <a href="#/appointments/${u.id}">${short(u.appointment_date)}, ${fmtTime(u.start_time)}</a><div class="text-secondary">${u.doctor_name}</div></li>`)}</ul>`
                    : html`<div class="card-body small text-secondary">No upcoming appointments.</div>`}</div>
                <div class="card"><div class="card-body small text-secondary">
                    <div class="mb-1"><span class="badge text-bg-light">Own doctor</span> ${own.name}</div>
                    Slots are ${av.slot_minutes} minutes. Crossed-out times are taken or already past.</div></div>
            </div>
        </div>`);

    // Changing doctor or date reloads the slots (the address changes, so Back works).
    const filter = ctx.el.querySelector('#slot-filter');
    filter.addEventListener('change', () => ctx.go(`/appointments/book/${patientId}`, { doctor_id: filter.doctor_id.value, date: filter.date.value, ...keep }));

    ctx.el.querySelectorAll('.slot-form').forEach((f) => {
        const btn = f.querySelector('button[type=submit]'), label = f.querySelector('.slot-label');
        f.addEventListener('change', (e) => {
            if (e.target.name === 'start_time') { btn.disabled = false; label.textContent = (moving ? 'Move to ' : 'Book ') + e.target.value; }
        });
        f.addEventListener('submit', async (e) => {
            e.preventDefault();
            const body = { doctor_id: f.dataset.doctor, appointment_date: f.dataset.date, start_time: f.start_time.value };
            await busy(btn, async () => {
                try {
                    const a = moving
                        ? await api.post(`/appointments/${moving.id}/reschedule`, body)
                        : await api.post('/appointments', { ...body, patient_id: patient.id });
                    toast('success', moving
                        ? `Appointment moved to ${short(a.appointment_date)} at ${fmtTime(a.start_time)}. The old booking was cancelled and its slot released.`
                        : 'Appointment booked and confirmed.');
                    ctx.go(`/appointments/${a.id}`, null, { hl: `appt-${a.id}` });
                } catch (err) {
                    toast('warning', err.message);
                    if (err.status === 409) ctx.go(`/appointments/book/${patientId}`, { doctor_id: doctor.id, date, ...keep }, { replace: true });
                }
            });
        });
    });
}
