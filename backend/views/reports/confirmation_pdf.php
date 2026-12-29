<?php
/**
 * PDF: appointment confirmation slip (Dompdf - CSS 2.1, tables for layout).
 * @var array  $a
 * @var string $ref
 * @var string $clinicName
 */
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 36px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1f2d2b; }
    .band { background: #0f766e; color: #fff; padding: 16px 20px; }
    .band td { color: #fff; }
    .clinic { font-size: 16px; font-weight: bold; }
    .sub { font-size: 10px; color: #cfe7e3; }
    .ref { font-size: 15px; font-weight: bold; text-align: right; }
    .box { border: 1px solid #dde5e3; border-top: 0; padding: 22px 20px; }
    .when { border: 2px solid #0f766e; text-align: center; padding: 12px; width: 170px; }
    .dow { font-size: 10px; color: #6b7d7b; text-transform: uppercase; }
    .day { font-size: 34px; font-weight: bold; line-height: 1.1; }
    .time { font-size: 20px; font-weight: bold; color: #0f766e; margin-top: 4px; }
    .det td { padding: 4px 0; }
    .det .k { color: #6b7d7b; width: 95px; }
    h4 { margin: 18px 0 6px; font-size: 11px; }
    ul { margin: 0; padding-left: 16px; }
    li { margin-bottom: 3px; }
    .foot { margin-top: 18px; padding-top: 8px; border-top: 1px solid #dde5e3; color: #8a9a98; font-size: 9px; }
</style>
</head>
<body>
<table class="band" width="100%" cellspacing="0">
    <tr>
        <td><div class="clinic"><?= e($clinicName) ?></div><div class="sub">Appointment confirmation</div></td>
        <td class="ref"><div class="sub" style="text-align:right">Reference</div><?= e($ref) ?></td>
    </tr>
</table>

<div class="box">
    <table width="100%" cellspacing="0">
        <tr>
            <td style="width:200px; vertical-align:top">
                <div class="when">
                    <div class="dow"><?= e(date('l', strtotime($a['appointment_date']))) ?></div>
                    <div class="day"><?= e(date('j', strtotime($a['appointment_date']))) ?></div>
                    <div><strong><?= e(date('F Y', strtotime($a['appointment_date']))) ?></strong></div>
                    <div class="time"><?= e(fmt_time($a['start_time'])) ?></div>
                </div>
            </td>
            <td style="vertical-align:top">
                <table class="det" width="100%">
                    <tr><td class="k">Patient</td><td><strong><?= e($a['patient_name']) ?></strong></td></tr>
                    <tr><td class="k">Patient no.</td><td><?= e($a['patient_number']) ?></td></tr>
                    <tr><td class="k">Date of birth</td><td><?= e(fmt_date($a['date_of_birth'])) ?></td></tr>
                    <tr><td class="k">Doctor</td><td><?= e($a['doctor_name']) ?></td></tr>
                    <tr><td class="k">Room</td><td><?= e($a['consulting_room']) ?></td></tr>
                </table>
            </td>
        </tr>
    </table>

    <h4>Please note</h4>
    <ul>
        <li>Arrive <strong>15 minutes early</strong> and give your patient number at the front desk to check in.</li>
        <li>Bring this slip and any medicines you are currently taking.</li>
        <li>Payment is made after you have seen the doctor.</li>
        <li>To cancel or change, contact reception and quote reference <strong><?= e($ref) ?></strong>.</li>
    </ul>

    <div class="foot">
        Booked by <?= e($a['booked_by_name']) ?> on <?= e(fmt_datetime($a['booked_at'])) ?> · Generated <?= e(date('d M Y, H:i')) ?>
    </div>
</div>
</body>
</html>
