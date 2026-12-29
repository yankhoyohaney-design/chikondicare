<?php
/**
 * PDF: patient prescription record (Doctor, Admin).
 * @var array  $patient
 * @var array  $history
 * @var string $clinicName
 */
use App\Models\Medicine;
use App\Models\Patient;
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 28px 32px 44px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1f2d2b; }
    .head { border-bottom: 3px solid #0f766e; padding-bottom: 8px; margin-bottom: 14px; }
    .clinic { font-size: 15px; font-weight: bold; color: #0f766e; }
    .title { font-size: 13px; font-weight: bold; margin-top: 2px; }
    .meta { width: 100%; margin-bottom: 14px; }
    .meta td { padding: 2px 0; }
    .k { color: #6b7d7b; width: 85px; }
    .visit { margin-bottom: 14px; page-break-inside: avoid; }
    .vh { background: #e6f4f2; padding: 6px 8px; }
    .vh .d { float: right; color: #50605e; }
    .notes { padding: 5px 8px; color: #50605e; }
    table.rx { width: 100%; border-collapse: collapse; margin-top: 2px; }
    table.rx th { text-align: left; font-size: 8.5px; text-transform: uppercase; color: #50605e; border-bottom: 1px solid #c9d6d3; padding: 4px 8px; }
    table.rx td { padding: 4px 8px; border-bottom: 1px solid #edf1f0; }
    .none { padding: 4px 8px; color: #8a9a98; font-style: italic; }
    .foot { position: fixed; bottom: -30px; left: 0; font-size: 8px; color: #8a9a98; }
</style>
</head>
<body>
<div class="foot">Generated <?= e(date('d M Y, H:i')) ?> · Confidential medical information</div>

<div class="head">
    <div class="clinic"><?= e($clinicName) ?></div>
    <div class="title">Patient prescription record</div>
</div>

<table class="meta">
    <tr><td class="k">Patient</td><td><strong><?= e($patient['full_name']) ?></strong></td>
        <td class="k">Patient no.</td><td><strong><?= e($patient['patient_number']) ?></strong></td></tr>
    <tr><td class="k">Date of birth</td><td><?= e(fmt_date($patient['date_of_birth'])) ?> (<?= Patient::age($patient['date_of_birth']) ?> yrs)</td>
        <td class="k">Gender</td><td><?= e(ucfirst($patient['gender'])) ?></td></tr>
    <tr><td class="k">Own doctor</td><td><?= e($patient['doctor_name']) ?></td>
        <td class="k">Consultations</td><td><?= count($history) ?></td></tr>
</table>

<?php if (!$history): ?>
    <p style="color:#8a9a98">No consultations recorded.</p>
<?php endif; ?>

<?php foreach ($history as $c): ?>
    <div class="visit">
        <div class="vh">
            <span class="d"><?= e(fmt_date($c['appointment_date'])) ?> · <?= e($c['doctor_name']) ?></span>
            <strong><?= e($c['diagnosis']) ?></strong>
        </div>
        <?php if ($c['notes']): ?><div class="notes"><?= nl2br(e($c['notes'])) ?></div><?php endif; ?>
        <?php if ($c['prescriptions']): ?>
            <table class="rx">
                <tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th></tr>
                <?php foreach ($c['prescriptions'] as $rx): ?>
                    <tr>
                        <td><strong><?= e(Medicine::label($rx)) ?></strong></td>
                        <td><?= e($rx['dosage']) ?></td>
                        <td><?= e($rx['frequency']) ?></td>
                        <td><?= e($rx['duration']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php else: ?>
            <div class="none">No medicines prescribed.</div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</body>
</html>
