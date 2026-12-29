/**
 * Small toolkit every screen uses: safe HTML templates, formatting,
 * toasts, form errors, pagination and the loading placeholder.
 */

// ---------------------------------------------------------------------
// Safe HTML. Everything inserted with ${...} is escaped, so a patient
// called <script> can never run code (no XSS). Use raw() only for HTML
// we built ourselves.
// ---------------------------------------------------------------------
class Raw { constructor(s) { this.s = s; } toString() { return this.s; } }
export const raw = (s) => new Raw(String(s));

export function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function part(v) {
    if (v instanceof Raw) return v.s;
    if (Array.isArray(v)) return v.map(part).join('');
    if (v === false || v === null || v === undefined) return '';
    return esc(v);
}

/** html`<td>${name}</td>` -> escaped HTML (returned as Raw so it can be nested). */
export function html(strings, ...values) {
    let out = strings[0];
    values.forEach((v, i) => { out += part(v) + strings[i + 1]; });
    return new Raw(out);
}

/** Put a template (or a list of templates) into an element. */
export function render(el, content) { el.innerHTML = part(content); }

// ---------------------------------------------------------------------
// Formatting (same rules as the PDF reports on the server)
// ---------------------------------------------------------------------
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

function parts(s) {
    const m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    return m ? { y: +m[1], mo: +m[2], d: +m[3], h: m[4], mi: m[5] } : null;
}
/** '2026-12-18' -> '18 Dec 2026' */
export const fmtDate = (s) => { const p = parts(s); return p ? `${String(p.d).padStart(2, '0')} ${MONTHS[p.mo - 1]} ${p.y}` : ''; };
/** '2026-12-18 14:05:00' -> '18 Dec 2026, 14:05' */
export const fmtDateTime = (s) => { const p = parts(s); return p ? `${fmtDate(s)}${p.h ? `, ${p.h}:${p.mi}` : ''}` : ''; };
/** '09:30:00' -> '09:30' */
export const fmtTime = (s) => (s ? String(s).slice(0, 5) : '');
/** '2026-12-18' -> 'Friday, 18 December 2026' */
export function fmtLongDate(s) {
    const p = parts(s); if (!p) return '';
    const d = new Date(p.y, p.mo - 1, p.d);
    return d.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}
export const dayName = (s) => { const p = parts(s); return p ? DAYS[new Date(p.y, p.mo - 1, p.d).getDay()] : ''; };
/** 20000 -> 'MK 20,000.00' */
export const money = (n) => 'MK ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
export function ageFrom(dob) {
    const p = parts(dob); if (!p) return '';
    const now = new Date(); let a = now.getFullYear() - p.y;
    if (now.getMonth() + 1 < p.mo || (now.getMonth() + 1 === p.mo && now.getDate() < p.d)) a--;
    return a;
}
export const cap = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : '');

const STATUS = { booked: 'Booked', checked_in: 'Checked in', completed: 'Completed', cancelled: 'Cancelled' };
export const STATUSES = STATUS;
/** Coloured pill for an appointment status. */
export const statusBadge = (s) => html`<span class="badge badge-status status-${s}">${STATUS[s] || cap(s)}</span>`;

// ---------------------------------------------------------------------
// Toasts (top right, close themselves) and inline alerts
// ---------------------------------------------------------------------
const ICONS = { success: 'check-circle-fill', danger: 'x-circle-fill', warning: 'exclamation-triangle-fill', info: 'info-circle-fill' };
const TITLES = { success: 'Done', danger: 'Error', warning: 'Note', info: 'Note' };

export function toast(type, message, title) {
    let box = document.querySelector('.cc-toasts');
    if (!box) {
        box = document.createElement('div');
        box.className = 'cc-toasts';
        box.setAttribute('aria-live', 'polite');
        document.body.appendChild(box);
    }
    const t = document.createElement('div');
    t.className = 'cc-toast ' + type;
    t.setAttribute('role', 'status');
    t.innerHTML = String(html`<i class="bi bi-${ICONS[type] || ICONS.info}"></i>
        <div><div class="cc-toast-title">${title || TITLES[type] || 'Note'}</div><div>${message}</div></div>
        <button type="button" class="btn-close" aria-label="Close"></button>`);
    t.querySelector('.btn-close').onclick = () => t.remove();
    box.appendChild(t);
    setTimeout(() => { t.classList.add('hide'); setTimeout(() => t.remove(), 350); }, type === 'danger' || type === 'warning' ? 9000 : 6000);
}

export const alertBox = (type, message) => html`
    <div class="alert alert-${type} d-flex align-items-start gap-2" role="alert">
        <i class="bi bi-${ICONS[type] || ICONS.info}"></i><div>${message}</div>
    </div>`;

/** Show an API error: field messages under their inputs (422) and a toast with the summary. */
export function showError(err, form) {
    if (form && err.status === 422) {
        showFieldErrors(form, err.errors);
    }
    toast(err.status === 409 || err.status === 422 ? 'warning' : 'danger', err.message);
}

// ---------------------------------------------------------------------
// Forms
// ---------------------------------------------------------------------

/** Read a form into a plain object. Checkboxes sharing a name ending in [] become arrays. */
export function formData(form) {
    const out = {};
    new FormData(form).forEach((v, k) => {
        if (k.endsWith('[]')) { (out[k.slice(0, -2)] ||= []).push(v); } else { out[k] = typeof v === 'string' ? v.trim() : v; }
    });
    form.querySelectorAll('input[type=checkbox][name$="[]"]').forEach((c) => { out[c.name.slice(0, -2)] ||= []; });
    return out;
}

export function clearFieldErrors(form) {
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    form.querySelectorAll('.invalid-feedback.js-error').forEach((el) => el.remove());
}

/** Put each 422 message under its field: {phone: ['Phone is not valid.']} */
export function showFieldErrors(form, errors) {
    clearFieldErrors(form);
    let first = null;
    Object.entries(errors || {}).forEach(([name, messages]) => {
        const field = form.querySelector(`[name="${name}"], [name="${name}[]"], [data-error-for="${name}"]`);
        const box = document.createElement('div');
        box.className = 'invalid-feedback js-error d-block';
        box.textContent = messages.join(' ');
        if (field) {
            field.classList.add('is-invalid');
            (field.closest('.input-group') || field.closest('[data-error-host]') || field).insertAdjacentElement('afterend', box);
            first ||= field;
        } else {
            form.prepend(box);
        }
    });
    first?.focus?.();
}

/** Disable a submit button while a request runs, with a spinner. */
export async function busy(button, task) {
    if (!button) return task();
    const old = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>' + old;
    try { return await task(); } finally { button.disabled = false; button.innerHTML = old; }
}

/** Common <select> options from a list. */
export const options = (rows, value, label, selected, placeholder) => html`
    ${placeholder !== undefined ? html`<option value="">${placeholder}</option>` : ''}
    ${rows.map((r) => html`<option value="${r[value]}" ${String(r[value]) === String(selected ?? '') ? raw('selected') : ''}>${typeof label === 'function' ? label(r) : r[label]}</option>`)}`;

// ---------------------------------------------------------------------
// Pagination bar (FR-SRCH-007..011)
// ---------------------------------------------------------------------
export function pager(meta) {
    if (!meta) return '';
    const pages = [];
    for (let i = 1; i <= meta.last_page; i++) {
        if (i === 1 || i === meta.last_page || Math.abs(i - meta.page) <= 2) pages.push(i);
        else if (pages[pages.length - 1] !== null) pages.push(null);
    }
    return html`
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 cc-pager">
        <div class="d-flex align-items-center gap-2 small text-secondary">
            <label class="mb-0" for="per_page">Show</label>
            <select id="per_page" class="form-select form-select-sm w-auto" data-per-page>
                ${[10, 25, 50, 100].map((n) => html`<option ${n === meta.per_page ? raw('selected') : ''}>${n}</option>`)}
            </select>
            <span>per page &middot; showing ${meta.from}–${meta.to} of ${meta.total.toLocaleString('en-US')}</span>
        </div>
        ${meta.last_page > 1 ? html`
        <nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">
            <li class="page-item ${meta.page <= 1 ? 'disabled' : ''}"><a class="page-link" href="#" data-page="${meta.page - 1}" aria-label="Previous">&laquo;</a></li>
            ${pages.map((n) => n === null
                ? html`<li class="page-item disabled"><span class="page-link">…</span></li>`
                : html`<li class="page-item ${n === meta.page ? 'active' : ''}"><a class="page-link" href="#" data-page="${n}">${n}</a></li>`)}
            <li class="page-item ${meta.page >= meta.last_page ? 'disabled' : ''}"><a class="page-link" href="#" data-page="${meta.page + 1}" aria-label="Next">&raquo;</a></li>
        </ul></nav>` : ''}
    </div>`;
}

/** Wire a pager inside `root`: onChange({page, per_page}). */
export function bindPager(root, onChange) {
    root.querySelectorAll('[data-page]').forEach((a) => a.addEventListener('click', (e) => {
        e.preventDefault();
        if (!a.closest('.disabled')) onChange({ page: a.dataset.page });
    }));
    root.querySelector('[data-per-page]')?.addEventListener('change', (e) => onChange({ page: 1, per_page: e.target.value }));
}

// ---------------------------------------------------------------------
// Little visual touches
// ---------------------------------------------------------------------
const reduceMotion = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Numbers on summary tiles count up from 0. */
export function countUp(root) {
    if (reduceMotion()) return;
    root.querySelectorAll('[data-count]').forEach((el) => {
        const target = parseInt(el.dataset.count, 10);
        if (!target || target < 2) return;
        let start = null; const dur = Math.min(900, 400 + target * 2);
        const step = (ts) => {
            start ??= ts;
            const p = Math.min(1, (ts - start) / dur);
            el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US');
            if (p < 1) requestAnimationFrame(step);
        };
        el.textContent = '0';
        requestAnimationFrame(step);
    });
}

/** Light up the element(s) with data-hl="key" (e.g. the row just saved). */
export function highlight(key, root = document) {
    if (!key) return;
    root.querySelectorAll(`[data-hl="${CSS.escape(key)}"]`).forEach((el, i) => {
        el.classList.remove('cc-highlight'); void el.offsetWidth; el.classList.add('cc-highlight');
        if (i === 0) {
            const r = el.getBoundingClientRect();
            if (r.top > innerHeight - 80 || r.bottom < 60) el.scrollIntoView({ block: 'center', behavior: reduceMotion() ? 'auto' : 'smooth' });
        }
    });
}

/** Scroll-reveal for timeline entries. */
export function reveal(root) {
    const items = root.querySelectorAll('.cc-reveal');
    if (!('IntersectionObserver' in window) || reduceMotion()) { items.forEach((el) => el.classList.add('is-in')); return; }
    const io = new IntersectionObserver((entries) => entries.forEach((en) => {
        if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
    }), { rootMargin: '0px 0px -40px 0px' });
    items.forEach((el) => io.observe(el));
}

export const skeleton = raw(`<div class="cc-skeleton show" aria-hidden="true">
    <div class="cc-skel cc-skel-title"></div><div class="cc-skel cc-skel-sub"></div>
    <div class="cc-skel-tiles"><div class="cc-skel cc-skel-tile"></div><div class="cc-skel cc-skel-tile"></div><div class="cc-skel cc-skel-tile"></div><div class="cc-skel cc-skel-tile"></div></div>
    <div class="cc-skel cc-skel-row head"></div><div class="cc-skel cc-skel-row"></div><div class="cc-skel cc-skel-row"></div><div class="cc-skel cc-skel-row"></div><div class="cc-skel cc-skel-row"></div></div>`);

/** Page heading used on every screen. */
export const pageHead = (title, subtitle, actions = '') => html`
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
        <div><h1 class="page-title">${title}</h1>${subtitle ? html`<p class="page-subtitle">${subtitle}</p>` : ''}</div>
        ${actions ? html`<div class="d-flex flex-wrap gap-2">${actions}</div>` : ''}
    </div>`;

export const emptyRow = (cols, text, icon = 'inbox') => html`
    <tr><td colspan="${cols}" class="text-center text-secondary py-5"><i class="bi bi-${icon} fs-3 d-block mb-2 opacity-50"></i>${text}</td></tr>`;
