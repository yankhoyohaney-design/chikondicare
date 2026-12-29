/**
 * Consultation fee (FR-ADM-014). Owner: Sharon.
 * A new fee is a new row with an effective date, so past receipts never change.
 *   GET /api/fees, POST /api/fees, DELETE /api/fees/{id}
 */
import { api } from '../core/api.js';
import { html, render, fmtDate, money, formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { action } from '../core/admin.js';

export default async function fees(ctx) {
    const { current, history, today } = await api.get('/fees');
    render(ctx.el, html`
        <div class="mb-4"><h1 class="page-title">Consultation fees</h1><p class="page-subtitle">The fee in force is pre-filled when attendants record a payment</p></div>
        <div class="row g-3">
            <div class="col-lg-5">
                <div class="card mb-3"><div class="card-body cc-stat"><div class="cc-stat-icon"><i class="bi bi-tags"></i></div><div>
                    <div class="cc-stat-label">Current fee</div><div class="cc-stat-value">${current ? money(current.amount) : 'Not set'}</div>
                    ${current ? html`<div class="small text-secondary">${current.description} · since ${fmtDate(current.effective_from)}</div>` : ''}</div></div></div>
                <div class="card"><div class="card-header">Set a new fee</div><div class="card-body"><form id="fee-form" novalidate>
                    <div class="mb-3"><label class="form-label required" for="description">Description</label>
                        <input class="form-control" id="description" name="description" maxlength="100" value="Standard consultation" required></div>
                    <div class="row g-2 mb-3">
                        <div class="col-6"><label class="form-label required" for="amount">Amount (MK)</label><input type="number" class="form-control" id="amount" name="amount" min="0" step="0.01" required></div>
                        <div class="col-6"><label class="form-label required" for="effective_from">Effective from</label><input type="date" class="form-control" id="effective_from" name="effective_from" min="${today}" value="${today}" required></div>
                    </div>
                    <button class="btn btn-primary w-100"><i class="bi bi-check2 me-1"></i>Save fee</button>
                    <div class="form-text">Past payments keep the fee they were charged.</div>
                </form></div></div>
            </div>
            <div class="col-lg-7"><div class="card"><div class="card-header">Fee history</div><div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Effective from</th><th>Description</th><th class="text-end">Amount</th><th>Set by</th><th></th></tr></thead><tbody>
                ${history.length ? '' : html`<tr><td colspan="5" class="text-center text-secondary py-4">No fees set yet.</td></tr>`}
                ${history.map((f) => { const isCurrent = current && f.id === current.id, future = f.effective_from > today; return html`
                    <tr class="${!isCurrent && !future ? 'text-secondary' : ''}" data-hl="fee-${f.id}">
                        <td class="text-nowrap">${fmtDate(f.effective_from)} ${isCurrent ? html`<span class="badge text-bg-success ms-1">Current</span>` : future ? html`<span class="badge text-bg-info ms-1">Scheduled</span>` : ''}</td>
                        <td>${f.description}</td><td class="text-end fw-semibold">${money(f.amount)}</td><td class="small">${f.created_by_name}</td>
                        <td class="text-end">${future ? html`<button class="btn btn-sm btn-link text-danger p-0" data-delete="${f.id}" title="Remove"><i class="bi bi-x-circle"></i></button>` : ''}</td></tr>`; })}
                </tbody></table></div></div></div>
        </div>`);

    const form = ctx.el.querySelector('#fee-form');
    form.addEventListener('submit', async (e) => {
        e.preventDefault(); clearFieldErrors(form);
        await busy(form.querySelector('button'), async () => {
            try { const r = await api.post('/fees', formData(form)); toast('success', r.message); ctx.go('/admin/fees'); }
            catch (err) { showError(err, form); }
        });
    });
    action(ctx.el, '[data-delete]', {
        confirmText: 'Remove this scheduled fee?',
        run: (b) => api.del(`/fees/${b.dataset.delete}`),
        done: () => { toast('success', 'Scheduled fee removed.'); ctx.go('/admin/fees'); },
    });
}
