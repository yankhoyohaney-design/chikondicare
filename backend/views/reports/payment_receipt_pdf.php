<?php
/**
 * PDF: payment receipt (Attendant, Admin).
 * @var array  $pay
 * @var string $clinicName
 */
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { size: A5 portrait; margin: 26px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #1f2d2b; }
    .band { background: #0f766e; color: #fff; padding: 12px 14px; }
    .clinic { font-size: 13px; font-weight: bold; }
    .sub { font-size: 9px; color: #cfe7e3; }
    .box { border: 1px solid #dde5e3; border-top: 0; padding: 16px 14px; }
    .amount { text-align: center; margin: 4px 0 16px; }
    .amount .lbl { color: #6b7d7b; font-size: 9px; text-transform: uppercase; }
    .amount .val { font-size: 24px; font-weight: bold; }
    .amount .paid { display: inline-block; margin-top: 4px; padding: 2px 10px; border: 1.5px solid #17663e; color: #17663e; font-weight: bold; font-size: 9px; letter-spacing: 1px; }
    table.d { width: 100%; border-collapse: collapse; }
    table.d td { padding: 5px 0; border-bottom: 1px solid #edf1f0; }
    table.d .k { color: #6b7d7b; width: 42%; }
    .thanks { margin-top: 16px; text-align: center; color: #50605e; }
    .foot { margin-top: 12px; text-align: center; font-size: 8px; color: #8a9a98; }
</style>
</head>
<body>
<div class="band">
    <div class="clinic"><?= e($clinicName) ?></div>
    <div class="sub">Official payment receipt</div>
</div>
<div class="box">
    <div class="amount">
        <div class="lbl">Amount paid</div>
        <div class="val"><?= e(money($pay['amount'])) ?></div>
        <div class="paid">PAID</div>
    </div>
    <table class="d">
        <tr><td class="k">Receipt number</td><td><strong><?= e($pay['receipt_number']) ?></strong></td></tr>
        <tr><td class="k">Date &amp; time</td><td><?= e(fmt_datetime($pay['paid_at'])) ?></td></tr>
        <tr><td class="k">Payment method</td><td><?= e($pay['method_name']) ?></td></tr>
        <tr><td class="k">Patient</td><td><strong><?= e($pay['patient_name']) ?></strong></td></tr>
        <tr><td class="k">Patient number</td><td><?= e($pay['patient_number']) ?></td></tr>
        <tr><td class="k">Service</td><td>Consultation, <?= e(fmt_date($pay['appointment_date'])) ?></td></tr>
        <tr><td class="k">Doctor</td><td><?= e($pay['doctor_name']) ?></td></tr>
        <tr><td class="k">Received by</td><td><?= e($pay['recorded_by_name']) ?></td></tr>
    </table>
    <div class="thanks">Thank you. Please keep this receipt for your records.</div>
    <div class="foot">Generated <?= e(date('d M Y, H:i')) ?></div>
</div>
</body>
</html>
