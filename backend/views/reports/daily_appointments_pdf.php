<?php
/**
 * PDF: daily appointment list for one doctor (rendered by Dompdf - CSS 2.1 only, no Bootstrap).
 * @var array  $doctor
 * @var string $date
 * @var array  $rows
 * @var array  $counts
 * @var string $clinicName
 */
use App\Models\Appointment;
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
    .meta { width: 100%; margin-bottom: 12px; }
    .meta td { padding: 2px 0; }
    .meta .k { color: #6b7d7b; width: 80px; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: #0f766e; color: #fff; text-align: left; padding: 6px; font-size: 9px; text-transform: uppercase; }
    table.list td { padding: 6px; border-bottom: 1px solid #dde5e3; }
    table.list tr.alt td { background: #f3f8f7; }
    tr.cancelled td { color: #9aa5a3; }
    .badge { padding: 2px 6px; border-radius: 8px; font-size: 8.5px; }
    .booked { background: #e0ecff; color: #1e4fa8; }
    .checked_in { background: #fff4d6; color: #8a5a00; }
    .completed { background: #dcf5e8; color: #17663e; }
    .cancelled-b { background: #fde2e2; color: #a12626; }
    .summary { margin-top: 12px; }
    .summary span { margin-right: 14px; }
    .foot { position: fixed; bottom: -30px; left: 0; font-size: 8px; color: #8a9a98; }
    .empty { text-align: center; color: #8a9a98; padding: 18px; }
</style>
</head>
<body>
<div class="foot">Generated <?= e(date('d M Y, H:i')) ?> · Confidential patient information</div>

<div class="head">
    <div class="clinic"><?= e($clinicName) ?></div>
    <div class="title">Daily appointment list</div>
</div>

<table class="meta">
    <tr><td class="k">Doctor</td><td><strong><?= e($doctor['name']) ?></strong> (<?= e($doctor['doctor_number']) ?>)</td>
        <td class="k">Date</td><td><strong><?= e(date('l, j F Y', strtotime($date))) ?></strong></td></tr>
    <tr><td class="k">Room</td><td><?= e($doctor['consulting_room']) ?></td>
        <td class="k">Type</td><td><?= $doctor['employment_type'] === 'visiting' ? 'Visiting doctor' : 'Full-time doctor' ?></td></tr>
</table>

<table class="list">
    <thead>
    <tr><th style="width:22px">#</th><th style="width:44px">Time</th><th>Patient no.</th><th>Patient name</th><th>Gender</th><th>Age</th><th>Phone</th><th>Status</th></tr>
    </thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="8" class="empty">No appointments on this day.</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $i => $r): ?>
        <tr class="<?= $i % 2 ? 'alt' : '' ?> <?= $r['status'] === 'cancelled' ? 'cancelled' : '' ?>">
            <td><?= $i + 1 ?></td>
            <td><strong><?= e(fmt_time($r['start_time'])) ?></strong></td>
            <td><?= e($r['patient_number']) ?></td>
            <td><?= e($r['patient_name']) ?></td>
            <td><?= e(ucfirst($r['gender'])) ?></td>
            <td><?= (int) \App\Models\Patient::age($r['date_of_birth']) ?></td>
            <td><?= e($r['patient_phone'] ?: '—') ?></td>
            <td><span class="badge <?= $r['status'] === 'cancelled' ? 'cancelled-b' : e($r['status']) ?>"><?= e(Appointment::STATUSES[$r['status']]) ?></span></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<div class="summary">
    <span><strong>Total:</strong> <?= count($rows) ?></span>
    <?php foreach (Appointment::STATUSES as $code => $label): ?>
        <span><strong><?= e($label) ?>:</strong> <?= (int) ($counts[$code] ?? 0) ?></span>
    <?php endforeach; ?>
</div>
</body>
</html>
