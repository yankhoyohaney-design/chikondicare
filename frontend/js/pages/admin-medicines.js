/**
 * Medicine catalogue (FR-ADM-012, 013). Owner: Sharon.
 *   list -> GET /api/medicines, PATCH /api/medicines/{id}/status, DELETE /api/medicines/{id}
 *   form -> GET /api/medicines/{id}, POST /api/medicines, PUT /api/medicines/{id}
 */
import { api } from '../core/api.js';
import { html, render, pager, pageHead, options, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { wireList } from '../core/components.js';
import { action } from '../core/admin.js';

export async function list(ctx) {
    const q = ctx.query;
    const res = await api.get('/medicines', q);
    render(ctx.el, html`
        ${pageHead('Medicine catalogue', 'Medicines doctors can prescribe',
            html`<a href="#/admin/medicines/new" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add medicine</a>`)}
        <div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" id="filters">
            <div class="col-md-7"><label class="form-label small" for="q">Name</label><input type="search" class="form-control" id="q" name="q" value="${q.q || ''}"></div>
            <div class="col-md-3"><label class="form-label small" for="status">Status</label>
                <select class="form-select" id="status" name="status">${options([{ v: 'active', l: 'Available' }, { v: 'inactive', l: 'Hidden' }], 'v', 'l', q.status, 'All')}</select></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill" title="Search"><i class="bi bi-search"></i></button>
                <button class="btn btn-outline-secondary" data-clear title="Clear"><i class="bi bi-x-lg"></i></button></div>
        </form></div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Name</th><th>Form</th><th>Strength</th><th>Prescribed</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            ${res.data.length ? '' : html`<tr><td colspan="6" class="text-center text-secondary py-5">No medicines found.</td></tr>`}
            ${res.data.map((m) => html`<tr class="${Number(m.is_active) ? '' : 'text-secondary'}" data-hl="med-${m.id}">
                <td class="fw-medium">${m.name}</td><td>${m.form || '—'}</td><td>${m.strength || '—'}</td><td>${m.times_prescribed}×</td>
                <td>${Number(m.is_active) ? html`<span class="badge text-bg-success">Available</span>` : html`<span class="badge text-bg-secondary">Hidden</span>`}</td>
                <td class="text-end text-nowrap"><a href="#/admin/medicines/${m.id}" class="btn btn-sm btn-outline-primary">Edit</a>
                    <button class="btn btn-sm btn-outline-secondary" data-toggle="${m.id}" data-active="${m.is_active}">${Number(m.is_active) ? 'Hide' : 'Show'}</button>
                    ${Number(m.times_prescribed) ? '' : html`<button class="btn btn-sm btn-outline-danger" title="Remove" data-delete="${m.id}" data-name="${m.name}"><i class="bi bi-trash"></i></button>`}</td></tr>`)}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));

    const reload = (r, b) => ctx.go(ctx.path, ctx.query, { hl: `med-${b.dataset.toggle}` });
    action(ctx.el, '[data-toggle]', { run: (b) => api.patch(`/medicines/${b.dataset.toggle}/status`, { is_active: !Number(b.dataset.active) }), done: reload });
    action(ctx.el, '[data-delete]', {
        confirmText: (b) => `Remove ${b.dataset.name} from the catalogue?`,
        run: (b) => api.del(`/medicines/${b.dataset.delete}`),
        done: (r, b) => { toast('success', `${b.dataset.name} removed from the catalogue.`); ctx.go(ctx.path, ctx.query); },
    });
}

export async function form(ctx) {
    const id = ctx.params.id;
    const cur = id ? await api.get(`/medicines/${id}`) : null;
    const m = cur?.medicine || {};
    render(ctx.el, html`
        ${pageHead(id ? 'Edit medicine' : 'Add medicine', 'Medicine catalogue',
            html`<a href="#/admin/medicines" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Catalogue</a>`)}
        <div class="card" style="max-width:640px"><div class="card-body p-4">
            ${cur?.used ? html`<div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i>This medicine appears in patient prescriptions. Changes will show on those records too.</div>` : ''}
            <form id="med-form" novalidate>
                <div class="mb-3"><label class="form-label required" for="name">Name</label>
                    <input class="form-control" id="name" name="name" maxlength="120" required autofocus value="${m.name || ''}" placeholder="e.g. Amoxicillin"></div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6"><label class="form-label" for="form">Form</label>
                        <input class="form-control" id="form" name="form" maxlength="40" list="forms" value="${m.form || ''}" placeholder="Tablet">
                        <datalist id="forms"><option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Suspension</option><option>Injection</option><option>Cream</option><option>Ointment</option><option>Drops</option><option>Sachet</option><option>Inhaler</option></datalist></div>
                    <div class="col-md-6"><label class="form-label" for="strength">Strength</label>
                        <input class="form-control" id="strength" name="strength" maxlength="40" value="${m.strength || ''}" placeholder="500mg"></div>
                </div>
                <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>${id ? 'Save changes' : 'Add to catalogue'}</button>
            </form></div></div>`);

    const f = ctx.el.querySelector('#med-form');
    f.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(f);
        await busy(f.querySelector('button'), async () => {
            try {
                const r = id ? await api.put(`/medicines/${id}`, formData(f)) : await api.post('/medicines', formData(f));
                toast('success', id ? 'Medicine updated.' : `${r.label} added to the catalogue.`);
                ctx.go('/admin/medicines', null, { hl: `med-${r.id}` });
            } catch (err) { showError(err, f); }
        });
    });
}
