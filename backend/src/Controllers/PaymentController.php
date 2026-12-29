<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Models\ClinicSetting;
use App\Models\Consultation;
use App\Models\FeeSetting;
use App\Models\Payment;
use App\Reports\Pdf;

/**
 * Payments REST resource (FR-PAY-001..009, FR-SRCH-006, 009). Owner: Grace.
 *
 *   GET  /api/payments                 all payments, search + filters + totals
 *   GET  /api/payments/pending         consultations waiting to be paid
 *   GET  /api/payments/new?consultation_id=  what the payment form needs
 *   POST /api/payments                 record a payment (201 Created)
 *   GET  /api/payments/{id}            one receipt
 *   GET  /api/payments/{id}/receipt.pdf
 */
final class PaymentController extends ApiController
{
    public function index(): array
    {
        $filters = [
            'q'         => mb_substr($this->query('q'), 0, 60),
            'date_from' => $this->queryDate('date_from'),
            'date_to'   => $this->queryDate('date_to'),
            'method_id' => (int) $this->query('method_id') ?: '',
        ];
        [$count, $total] = Payment::totals($filters);
        $p = Paginator::fromRequest($count);
        return $this->paged(Payment::search($filters, $p->perPage, $p->offset), $p, [
            'total_amount' => (float) $total,
            'methods'      => Payment::methods(),
        ]);
    }

    public function pending(): array
    {
        $q = mb_substr($this->query('q'), 0, 60);
        return ['data' => Consultation::awaitingPayment($q ?: null)];
    }

    /** The payment form: the consultation, today's fee and the payment methods. */
    public function form(): array
    {
        $id = (int) $this->query('consultation_id');
        $c  = Consultation::find($id) ?? throw new HttpException(404, 'Consultation not found.');
        if (Consultation::isPaid($id)) {
            throw new HttpException(409, 'This consultation has already been paid.', 'already_paid');
        }
        return ['consultation' => $c, 'fee' => FeeSetting::current(), 'methods' => Payment::methods()];
    }

    public function store(): array
    {
        $data = $this->validate([
            'consultation_id'   => 'required|integer|exists:consultations,id',
            'amount'            => 'required|numeric|min_value:0|max_value:10000000',
            'payment_method_id' => 'required|integer|exists:payment_methods,id',
        ], ['payment_method_id' => 'Payment method', 'consultation_id' => 'Consultation']);

        $id = Payment::record((int) $data['consultation_id'], round((float) $data['amount'], 2),
                              (int) $data['payment_method_id'], (int) Auth::id());
        if ($id === null) {
            // One payment per consultation, enforced by a UNIQUE key in the database.
            throw new HttpException(409, 'This consultation has already been paid - no second payment was recorded.', 'already_paid');
        }

        $this->status(201);
        return Payment::find($id);
    }

    public function show(int $id): array
    {
        return Payment::find($id) ?? throw new HttpException(404, 'Payment not found.');
    }

    /** FR-PAY-008: the receipt as an A5 PDF. */
    public function receiptPdf(int $id): void
    {
        $pay = Payment::find($id) ?? throw new HttpException(404, 'Payment not found.');
        Pdf::stream('reports/payment_receipt_pdf', [
            'pay'        => $pay,
            'clinicName' => ClinicSetting::clinicName(),
        ], 'receipt_' . $pay['receipt_number'] . '.pdf', 'portrait', false, 'A5');
    }
}
