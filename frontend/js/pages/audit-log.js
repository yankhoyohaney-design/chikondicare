/**
 * FR-ADM-015: staff login / logout audit trail. Owner: Yankho.
 *   GET /api/audit-logs
 */
import { api } from '../core/api.js';
import { html, render, fmtDateTime, pager, options } from '../core/ui.js';
import { wireList } from '../core/components.js';

export default async function auditLog(ctx) {
    const q = ctx.query;
    const res = await api.get('/audit-logs', q);
    render(ctx.el, html`
        <div class="mb-4"><h1 class="page-title">Audit log</h1><p class="page-subtitle">Staff login and logout activity</p></div>
        <div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" id="filters">
            <div class="col-md-3"><label class="form-label small" for="username">Username</label><input type="text" class="form-control" id="username" name="username" value="${q.username || ''}" placeholder="Search username"></div>
            <div class="col-md-3"><label class="form-label small" for="action">Activity</label>
                <select class="form-select" id="action" name="action">${options(res.actions, 'code', 'label', q.action, 'All activity')}</select></div>
            <div class="col-md-2"><label class="form-label small" for="date_from">From</label><input type="date" class="form-control" id="date_from" name="date_from" value="${q.date_from || ''}"></div>
            <div class="col-md-2"><label class="form-label small" for="date_to">To</label><input type="date" class="form-control" id="date_to" name="date_to" value="${q.date_to || ''}"></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill"><i class="bi bi-funnel me-1"></i>Filter</button>
                <button class="btn btn-outline-secondary" data-clear title="Clear filters"><i class="bi bi-x-lg"></i></button></div>
        </form></div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date &amp; time</th><th>Username</th><th>Staff member</th><th>Activity</th><th>IP address</th></tr></thead><tbody>
            ${res.data.length ? '' : html`<tr><td colspan="5" class="text-center text-secondary py-4">No activity matches your filters.</td></tr>`}
            ${res.data.map((l) => html`<tr><td class="text-nowrap">${fmtDateTime(l.created_at)}</td><td><code>${l.username_attempted}</code></td>
                <td>${l.staff_name || html`<span class="text-secondary">Unknown user</span>`}</td>
                <td><span class="badge text-bg-${l.action_colour}">${l.action_label}</span>${l.patient_id ? html` <span class="text-secondary small">patient ID ${l.patient_id}</span>` : ''}</td><td class="text-secondary small">${l.ip_address}</td></tr>`)}
            </tbody></table></div></div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}
