/**
 * Payments (FR-PAY-001..009, FR-SRCH-006, 009). Owner: Grace.
 *   list    -> GET  /api/payments
 *   pending -> GET  /api/payments/pending
 *   form    -> GET  /api/payments/new?consultation_id=, POST /api/payments
 *   show    -> GET  /api/payments/{id}  (+ /receipt.pdf)
 */
import { api } from '../core/api.js';
import { html, render, fmtDateTime, fmtDate, money, today, pager, pageHead, emptyRow, options,
         formData, showError, clearFieldErrors, busy, toast } from '../core/ui.js';
import { patientBanner, wireList } from '../core/components.js';

const receiptPdf = (id) => api.fileUrl(`/payments/${id}/receipt.pdf`);

export async function list(ctx) {
    const q = ctx.query;
    const res = await api.get('/payments', q);
    const t = today(), month = t.slice(0, 8) + '01';

    render(ctx.el, html`
        ${pageHead('Payments', 'Search and review recorded payments',
            ctx.user.role === 'attendant' ? html`<a href="#/payments/pending" class="btn btn-primary"><i class="bi bi-cash-coin me-1"></i>Record a payment</a>` : '')}
        <div class="card mb-3"><div class="card-body">
            <form class="row g-2 align-items-end" id="filters">
                <div class="col-lg-4 col-md-6"><label class="form-label small" for="q">Receipt no., patient no. or name</label>
                    <input type="search" class="form-control" id="q" name="q" value="${q.q || ''}" placeholder="e.g. RCT-20261118-000001"></div>
                <div class="col-lg-2 col-md-3 col-6"><label class="form-label small" for="date_from">From</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" value="${q.date_from || ''}"></div>
                <div class="col-lg-2 col-md-3 col-6"><label class="form-label small" for="date_to">To</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" value="${q.date_to || ''}"></div>
                <div class="col-lg-2 col-md-6"><label class="form-label small" for="method_id">Method</label>
                    <select class="form-select" id="method_id" name="method_id">${options(res.methods, 'id', 'name', q.method_id, 'All methods')}</select></div>
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button class="btn btn-primary flex-fill"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <button class="btn btn-outline-secondary" data-clear title="Clear"><i class="bi bi-x-lg"></i></button></div>
            </form>
            <div class="mt-2 small"><span class="text-secondary me-1">Quick:</span>
                <a class="me-2" href="#/payments?date_from=${t}&date_to=${t}">Today</a>
                <a href="#/payments?date_from=${month}&date_to=${t}">This month</a></div>
        </div></div>
        <div class="card">
            <div class="card-header d-flex justify-content-between"><span>${res.meta.total} payment${res.meta.total === 1 ? '' : 's'}</span>
                <span>Total: <strong>${money(res.total_amount)}</strong></span></div>
            <div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead><tr><th>Receipt no.</th><th>Date &amp; time</th><th>Patient</th><th>Method</th><th class="text-end">Amount</th><th></th></tr></thead><tbody>
                ${res.data.length ? '' : emptyRow(6, 'No payments match your filters.', 'receipt')}
                ${res.data.map((p) => html`<tr data-hl="pay-${p.id}">
                    <td><code>${p.receipt_number}</code></td><td class="text-nowrap">${fmtDateTime(p.paid_at)}</td>
                    <td><div class="fw-medium">${p.patient_name}</div><div class="small text-secondary">${p.patient_number}</div></td>
                    <td>${p.method_name}</td><td class="text-end fw-semibold">${money(p.amount)}</td>
                    <td class="text-end text-nowrap"><a href="#/payments/${p.id}" class="btn btn-sm btn-outline-primary">View</a>
                        <a href="${receiptPdf(p.id)}" target="_blank" class="btn btn-sm btn-outline-danger" title="Receipt PDF"><i class="bi bi-file-earmark-pdf"></i></a></td></tr>`)}
                </tbody></table></div>
        </div>
        ${pager(res.meta)}`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}

export async function pending(ctx) {
    const q = ctx.query.q || '';
    const res = await api.get('/payments/pending', { q });
    render(ctx.el, html`
        ${pageHead('Record a payment', 'Patients who have seen the doctor and still need to pay',
            html`<a href="#/payments" class="btn btn-outline-secondary"><i class="bi bi-receipt me-1"></i>All payments</a>`)}
        <div class="card mb-3"><div class="card-body"><form class="d-flex gap-2" id="filters">
            <input type="search" class="form-control" name="q" value="${q}" placeholder="Patient number or name" autofocus aria-label="Search">
            <button class="btn btn-primary"><i class="bi bi-search me-1"></i>Find</button></form></div></div>
        <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Seen</th><th>Patient</th><th>Doctor</th><th>Diagnosis</th><th></th></tr></thead><tbody>
            ${res.data.length ? '' : emptyRow(5, q ? 'No unpaid consultation for that patient.' : 'Nobody is waiting to pay.', 'check2-all')}
            ${res.data.map((c) => html`<tr data-hl="unpaid-${c.id}">
                <td class="text-nowrap">${fmtDateTime(c.created_at)}</td>
                <td><div class="fw-medium">${c.patient_name}</div><div class="small text-secondary">${c.patient_number}</div></td>
                <td>${c.doctor_name}</td><td class="small">${c.diagnosis}</td>
                <td class="text-end"><a href="#/payments/new/${c.id}" class="btn btn-sm btn-primary"><i class="bi bi-cash me-1"></i>Take payment</a></td></tr>`)}
            </tbody></table></div></div>`);
    wireList(ctx, ctx.el.querySelector('#filters'));
}

export async function form(ctx) {
    let res;
    try {
        res = await api.get('/payments/new', { consultation_id: ctx.params.id });
    } catch (err) {
        if (err.code === 'already_paid') { toast('info', err.message); ctx.go('/payments', null, { replace: true }); return; }
        throw err;
    }
    const { consultation: c, fee, methods } = res;
    const feeAmount = fee ? Number(fee.amount).toFixed(2) : '0.00';

    render(ctx.el, html`
        ${patientBanner(c, html`<a href="#/payments/pending" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>`)}
        <div class="row g-3">
            <div class="col-lg-5 order-lg-2"><div class="card"><div class="card-header">Consultation</div><div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-5 text-secondary fw-normal">Patient</dt><dd class="col-7 fw-semibold">${c.patient_name}</dd>
                    <dt class="col-5 text-secondary fw-normal">Patient no.</dt><dd class="col-7">${c.patient_number}</dd>
                    <dt class="col-5 text-secondary fw-normal">Doctor</dt><dd class="col-7">${c.doctor_name}</dd>
                    <dt class="col-5 text-secondary fw-normal">Seen</dt><dd class="col-7">${fmtDateTime(c.created_at)}</dd>
                    <dt class="col-5 text-secondary fw-normal">Diagnosis</dt><dd class="col-7 mb-0">${c.diagnosis}</dd>
                </dl></div></div></div>
            <div class="col-lg-7 order-lg-1"><div class="card"><div class="card-body p-4">
                <form id="pay-form" novalidate>
                    <div class="mb-3"><label class="form-label required" for="amount">Amount paid (MK)</label>
                        <div class="input-group input-group-lg"><span class="input-group-text">MK</span>
                            <input type="number" class="form-control" id="amount" name="amount" min="0" step="0.01" required value="${feeAmount}"></div>
                        <div class="form-text">${fee ? `Current fee: ${money(fee.amount)} (${fee.description}). Change only if a waiver or discount applies.` : 'No consultation fee has been set by the administrator.'}</div></div>
                    <label class="form-label required d-block">Payment method</label>
                    <div class="row g-2 mb-4" data-error-for="payment_method_id" data-error-host>${methods.map((m) => html`
                        <div class="col-6 col-md-3"><input type="radio" class="btn-check" name="payment_method_id" id="pm${m.id}" value="${m.id}">
                            <label class="btn btn-outline-primary w-100 py-2" for="pm${m.id}">${m.name}</label></div>`)}
                    </div>
                    <button class="btn btn-primary btn-lg w-100"><i class="bi bi-check2-circle me-1"></i>Record payment &amp; issue receipt</button>
                </form></div></div></div>
        </div>`);

    const f = ctx.el.querySelector('#pay-form');
    f.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearFieldErrors(f);
        const data = formData(f);
        if (!confirm(`Record payment of MK ${Number(data.amount || 0).toLocaleString()}?`)) return;
        await busy(f.querySelector('button'), async () => {
            try {
                const pay = await api.post('/payments', { ...data, consultation_id: c.id });
                toast('success', 'Payment recorded. Print or download the receipt for the patient.');
                ctx.go(`/payments/${pay.id}`, null, { hl: `pay-${pay.id}` });
            } catch (err) {
                if (err.code === 'already_paid') { toast('warning', err.message); ctx.go('/payments', { q: c.patient_number }); return; }
                showError(err, f);
            }
        });
    });
}

export async function show(ctx) {
    const p = await api.get(`/payments/${ctx.params.id}`);
    render(ctx.el, html`
        ${pageHead(`Receipt ${p.receipt_number}`, `Recorded ${fmtDateTime(p.paid_at)} by ${p.recorded_by_name}`, html`
            <a href="#/payments" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Payments</a>
            <a href="${receiptPdf(p.id)}" target="_blank" class="btn btn-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Receipt PDF</a>`)}
        <div class="card mx-auto" style="max-width:560px" data-hl="pay-${p.id}"><div class="card-body p-4">
            <div class="text-center mb-4">
                <div class="cc-stat-icon mx-auto mb-2" style="width:56px;height:56px"><i class="bi bi-check2-circle fs-3"></i></div>
                <div class="text-secondary small">Amount paid</div>
                <div class="display-6 fw-bold">${money(p.amount)}</div>
                <div class="small text-secondary">via ${p.method_name}</div></div>
            <dl class="row small mb-0">
                <dt class="col-5 text-secondary fw-normal">Receipt no.</dt><dd class="col-7"><code>${p.receipt_number}</code></dd>
                <dt class="col-5 text-secondary fw-normal">Date &amp; time</dt><dd class="col-7">${fmtDateTime(p.paid_at)}</dd>
                <dt class="col-5 text-secondary fw-normal">Patient</dt><dd class="col-7 fw-semibold">${p.patient_name}</dd>
                <dt class="col-5 text-secondary fw-normal">Patient no.</dt><dd class="col-7">${p.patient_number}</dd>
                <dt class="col-5 text-secondary fw-normal">Consultation</dt><dd class="col-7">${fmtDate(p.appointment_date)} with ${p.doctor_name}</dd>
                <dt class="col-5 text-secondary fw-normal">Received by</dt><dd class="col-7 mb-0">${p.recorded_by_name}</dd>
            </dl></div></div>`);
}
