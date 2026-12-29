/**
 * Clinic settings + the waiting-room screen link. Owner: Sharon.
 *   GET /api/settings, PUT /api/settings, POST /api/settings/display-key
 */
import { api } from '../core/api.js';
import { html, render, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';

export default async function settings(ctx) {
    const res = await api.get('/settings');
    const s = res.settings;
    // The TV page lives next to this app: .../frontend/display.html?key=...
    const displayUrl = new URL('display.html?key=' + res.display_key, location.href.split('#')[0]).href;
    const lanUrl = res.server_ip && ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname)
        ? displayUrl.replace('//' + location.host, '//' + res.server_ip + (location.port ? ':' + location.port : '')) : null;

    render(ctx.el, html`
        <div class="mb-4"><h1 class="page-title">Clinic settings</h1><p class="page-subtitle">Opening hours and booking rules used when reception books appointments</p></div>
        <form id="settings-form" novalidate><div class="row g-3">
            <div class="col-xl-8">
                <div class="card mb-3"><div class="card-header">Clinic</div><div class="card-body">
                    <label class="form-label required" for="clinic_name">Clinic name</label>
                    <input class="form-control" id="clinic_name" name="clinic_name" maxlength="120" value="${s.clinic_name}" required>
                    <div class="form-text">Printed on confirmations, receipts and reports.</div></div></div>
                <div class="card mb-3"><div class="card-header">Opening hours</div><div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-sm-4"><label class="form-label required" for="clinic_open">Opens</label><input type="time" class="form-control" id="clinic_open" name="clinic_open" value="${s.clinic_open}" required></div>
                        <div class="col-sm-4"><label class="form-label required" for="clinic_close">Closes</label><input type="time" class="form-control" id="clinic_close" name="clinic_close" value="${s.clinic_close}" required></div>
                        <div class="col-sm-4"><label class="form-label required" for="slot_minutes">Appointment length</label>
                            <select class="form-select" id="slot_minutes" name="slot_minutes">${res.slot_options.map((m) => html`<option value="${m}" ${m === s.slot_minutes ? 'selected' : ''}>${m} minutes</option>`)}</select></div>
                    </div>
                    <label class="form-label required d-block">Working days</label>
                    <div class="d-flex flex-wrap gap-2" data-error-for="working_days" data-error-host>${Object.entries(res.days).map(([n, label]) => html`
                        <input type="checkbox" class="btn-check" name="working_days[]" id="day${n}" value="${n}" ${s.working_days.includes(Number(n)) ? 'checked' : ''}>
                        <label class="btn btn-outline-primary" for="day${n}" style="min-width:64px">${label.slice(0, 3)}</label>`)}</div>
                    <div class="form-text mt-2">Full-time doctors can be booked on these days. Visiting doctors follow their own visit schedule.</div>
                </div></div>
                <div class="card mb-3"><div class="card-header">Booking window</div><div class="card-body">
                    <label class="form-label required" for="booking_days_ahead">Patients can book up to</label>
                    <div class="input-group" style="max-width:240px"><input type="number" class="form-control" id="booking_days_ahead" name="booking_days_ahead" min="1" max="365" value="${s.booking_days_ahead}" required>
                        <span class="input-group-text">days ahead</span></div></div></div>
                <button class="btn btn-primary btn-lg"><i class="bi bi-check2 me-1"></i>Save settings</button>
            </div>
            <div class="col-xl-4"><div class="card"><div class="card-header"><i class="bi bi-eye me-1"></i>Preview</div><div class="card-body">
                <div class="cc-stat mb-3"><div class="cc-stat-icon"><i class="bi bi-grid-3x3-gap"></i></div>
                    <div><div class="cc-stat-value" id="pv-slots">–</div><div class="cc-stat-label">slots per doctor per day</div></div></div>
                <div class="small text-secondary mb-2">First and last slots:</div><div class="small" id="pv-range">–</div><hr>
                <p class="small text-secondary mb-0"><i class="bi bi-info-circle me-1"></i>Existing appointments keep their times. Changes apply to new bookings only.</p>
            </div></div></div>
        </div></form>
        <div class="card mt-4" id="display"><div class="card-header"><i class="bi bi-tv me-1"></i>Waiting-room screen</div><div class="card-body">
            <p class="text-secondary mb-3">Open this link on a TV or spare laptop in the waiting area. It shows each doctor's queue and
                announces patients when a doctor presses <strong>Call</strong>. Nobody signs in on that screen, so treat the link like a password.
                Only first names, an initial and the last digits of the patient number are shown.</p>
            <label class="form-label" for="display-url">Display link</label>
            <div class="input-group mb-2"><input class="form-control font-monospace" id="display-url" value="${displayUrl}" readonly>
                <button class="btn btn-outline-primary" type="button" data-copy="#display-url"><i class="bi bi-clipboard me-1"></i>Copy</button>
                <a class="btn btn-primary" href="${displayUrl}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>Open</a></div>
            ${lanUrl ? html`<div class="form-text mb-3"><i class="bi bi-wifi me-1"></i>From another device on the same network use:
                <code id="display-lan">${lanUrl}</code> <button class="btn btn-link btn-sm p-0 ms-1 align-baseline" type="button" data-copy="#display-lan">Copy</button></div>` : ''}
            <button class="btn btn-outline-danger btn-sm" id="new-key"><i class="bi bi-arrow-repeat me-1"></i>Create a new link</button>
        </div></div>`);

    const f = ctx.el.querySelector('#settings-form');
    const mins = (t) => { const p = (t || '').split(':'); return p.length < 2 ? NaN : (+p[0]) * 60 + (+p[1]); };
    const hhmm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
    const preview = () => {
        const o = mins(f.clinic_open.value), c = mins(f.clinic_close.value), sl = +f.slot_minutes.value, n = Math.floor((c - o) / sl), ok = !isNaN(n) && n > 0;
        ctx.el.querySelector('#pv-slots').textContent = ok ? n : '0';
        ctx.el.querySelector('#pv-range').textContent = ok ? `${hhmm(o)} … ${hhmm(o + (n - 1) * sl)} (ends ${hhmm(o + n * sl)})` : 'Opening hours are too short.';
    };
    ['clinic_open', 'clinic_close', 'slot_minutes'].forEach((n) => f[n].addEventListener('input', preview));
    preview();

    f.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(f);
        await busy(f.querySelector('button.btn-lg'), async () => {
            try { const r = await api.put('/settings', formData(f)); toast('success', r.message); }
            catch (err) { showError(err, f); }
        });
    });

    ctx.el.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', () => {
        const src = ctx.el.querySelector(b.dataset.copy), text = src.value || src.textContent;
        navigator.clipboard?.writeText(text).catch(() => { src.select?.(); document.execCommand('copy'); });
        const old = b.innerHTML; b.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied'; setTimeout(() => { b.innerHTML = old; }, 1600);
    }));
    ctx.el.querySelector('#new-key').addEventListener('click', async () => {
        if (!confirm('Create a new link? Screens using the current link will stop working until you open the new one.')) return;
        const r = await api.post('/settings/display-key');
        toast('success', r.message);
        ctx.go('/admin/settings');
    });
}
