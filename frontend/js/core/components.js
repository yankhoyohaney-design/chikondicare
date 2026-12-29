/**
 * Pieces several screens share: the patient banner, the patient timeline,
 * tabs, and the filter-form / pager wiring used by every list.
 */
import { html, raw, fmtDate, ageFrom, cap, bindPager, reveal } from './ui.js';

/** OpenMRS-style patient banner across the top of patient screens. */
export function patientBanner(p, actions = '') {
    const first = p.first_name ?? p.patient_first_name ?? '';
    const last = p.last_name ?? p.patient_last_name ?? '';
    const name = p.full_name ?? p.patient_name ?? `${first} ${last}`.trim();
    const [f, l] = first ? [first, last] : (name.split(' ').concat(['']));
    const dob = p.date_of_birth;
    const bits = [p.gender && cap(p.gender), dob && `${ageFrom(dob)} yrs`, dob && fmtDate(dob)].filter(Boolean);
    return html`<section class="cc-patient-banner" aria-label="Patient" data-hl="patient-${p.id ?? ''}">
        <span class="cc-avatar" aria-hidden="true">${(String(f)[0] || '') + (String(l)[0] || '')}</span>
        <div>
            <div class="cc-pb-name">${name}</div>
            <div class="cc-pb-demo">${raw(bits.map((b) => html`${b}`).join('<span class="sep">&middot;</span>'))}</div>
            <div class="cc-pb-ids">
                ${p.patient_number ? html`<span class="cc-pb-id">Patient no. <strong>${p.patient_number}</strong></span>` : ''}
                ${(p.phone ?? p.patient_phone) ? html`<span class="cc-pb-id"><i class="bi bi-telephone me-1"></i>${p.phone ?? p.patient_phone}</span>` : ''}
                ${p.doctor_name && !p.patient_name ? html`<span class="cc-pb-id">Own doctor: ${p.doctor_name}</span>` : ''}
            </div>
        </div>
        ${actions ? html`<div class="cc-pb-actions">${actions}</div>` : ''}
    </section>`;
}

const D3 = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const M3 = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const two = (n) => String(n).padStart(2, '0');
const tsDay = (ts) => { const d = new Date(ts * 1000); return `${D3[d.getDay()]} ${d.getDate()} ${M3[d.getMonth()]} ${d.getFullYear()}`; };
const tsTime = (ts) => { const d = new Date(ts * 1000); return `${two(d.getHours())}:${two(d.getMinutes())}`; };
const stepTime = (s) => { if (!s) return ''; const m = String(s).match(/^\d{4}-(\d{2})-(\d{2}) (\d{2}):(\d{2})/); return m ? `${+m[2]} ${M3[+m[1] - 1]}, ${m[3]}:${m[4]}` : ''; };
export const medLabel = (r) => ((r.medicine_name ?? r.name ?? '') + ' ' + (r.strength || '') + (r.form ? ` (${r.form})` : '')).replace(/\s+/g, ' ').trim();

/** The patient's whole story, newest month first (data from the API's PatientTimeline). */
export function timeline(groups) {
    const entries = Object.entries(groups || {});
    if (!entries.length) return html`<div class="text-center text-secondary py-5">No history yet.</div>`;
    return html`<div class="cc-tl">${entries.map(([group, items]) => html`
        <div class="cc-tl-group">${group}</div>
        ${items.map((e) => html`<article class="cc-tl-item cc-reveal" ${e.id ? html`data-hl="appt-${e.id}"` : ''}>
            <span class="cc-tl-node t-${e.type}"><i class="bi bi-${e.icon}"></i></span>
            <div class="cc-tl-card">
                <div class="cc-tl-head"><span class="cc-tl-title">${e.title}</span>
                    <span class="cc-tl-when">${tsDay(e.at)}${e.type !== 'registered' ? ` · ${tsTime(e.at)}` : ''}</span></div>
                <div class="cc-tl-detail">${e.type !== 'registered' ? `${e.doctor}${e.room ? ' · ' + e.room : ''}` : `Own doctor: ${e.doctor}`}</div>
                <div class="cc-steps">${e.steps.map((s, i) => html`
                    ${i ? html`<i class="bi bi-chevron-right cc-step-sep" aria-hidden="true"></i>` : ''}
                    <span class="cc-step" title="${[s.by, s.note].filter(Boolean).join(' ')}"><i class="bi bi-${s.icon}"></i>
                        ${s.link ? html`<a href="#${s.link}">${s.label}</a>` : s.label}
                        ${s.when ? html`<span class="cc-step-time">${stepTime(s.when)}</span>` : ''}</span>`)}
                </div>
                ${e.steps.filter((s) => s.note).map((s) => html`<div class="small text-secondary mt-1"><i class="bi bi-chat-left-text me-1"></i>${s.note}</div>`)}
                ${e.notes ? html`<div class="cc-tl-detail mt-2" style="white-space:pre-line">${e.notes}</div>` : ''}
                ${e.rx && e.rx.length ? html`<ul class="cc-tl-rx">${e.rx.map((r) => html`<li><i class="bi bi-capsule me-1"></i><strong>${medLabel(r)}</strong> — ${r.dosage}, ${r.frequency}, for ${r.duration}</li>`)}</ul>` : ''}
            </div></article>`)}`)}</div>`;
}

/** Tabs: <div class="cc-tabs"> buttons with aria-controls + matching panels. */
export function bindTabs(root) {
    const tabs = root.querySelectorAll('.cc-tabs [role=tab]');
    const open = (id) => tabs.forEach((t) => {
        const on = t.getAttribute('aria-controls') === id;
        t.setAttribute('aria-selected', on);
        const panel = root.querySelector('#' + t.getAttribute('aria-controls'));
        panel.hidden = !on;
        if (on) panel.querySelectorAll('.cc-reveal:not(.is-in)').forEach((el) => el.classList.add('is-in'));
    });
    tabs.forEach((t) => t.addEventListener('click', () => open(t.getAttribute('aria-controls'))));
    reveal(root);
}

/**
 * List screens: the filter form changes the address (#/patients?q=banda) and
 * the screen reloads from it, so Back/Forward and bookmarks work.
 */
export function wireList(ctx, form, extra = {}) {
    form?.addEventListener('submit', (e) => {
        e.preventDefault();
        const q = Object.fromEntries([...new FormData(form)].map(([k, v]) => [k, String(v).trim()]));
        ctx.go(ctx.path, { ...q, ...extra, page: 1, per_page: ctx.query.per_page });
    });
    form?.querySelector('[data-clear]')?.addEventListener('click', (e) => { e.preventDefault(); ctx.go(ctx.path, extra); });
    bindPager(ctx.el, (change) => ctx.go(ctx.path, { ...ctx.query, ...change }));
}
