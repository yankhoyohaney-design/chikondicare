<?php
/**
 * PDF: visiting doctor schedule (rendered by Dompdf - CSS 2.1 only, no Bootstrap).
 * @var array  $doctors
 * @var string $clinicName
 */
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
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: #0f766e; color: #fff; text-align: left; padding: 6px; font-size: 9px; text-transform: uppercase; }
    table.list td { padding: 6px; border-bottom: 1px solid #dde5e3; }
    table.list tr.alt td { background: #f3f8f7; }
    .summary { margin-top: 12px; }
    .foot { position: fixed; bottom: -30px; left: 0; font-size: 8px; color: #8a9a98; }
    .empty { text-align: center; color: #8a9a98; padding: 18px; }
</style>
</head>
<body>
<div class="foot">Generated <?= e(date('d M Y, H:i')) ?></div>

<div class="head">
    <div class="clinic"><?= e($clinicName) ?></div>
    <div class="title">Visiting doctor schedule</div>
</div>

<table class="list">
    <thead>
    <tr><th style="width:22px">#</th><th>Doctor</th><th>Telephone</th><th>Consulting room</th><th>Next visit date</th><th>Start time</th><th>Duration</th></tr>
    </thead>
    <tbody>
    <?php if (!$doctors): ?>
        <tr><td colspan="7" class="empty">No active visiting doctors.</td></tr>
    <?php endif; ?>
    <?php foreach ($doctors as $i => $d): ?>
        <?php $upcoming = $d['next_visit_date'] && $d['next_visit_date'] >= date('Y-m-d'); ?>
        <tr class="<?= $i % 2 ? 'alt' : '' ?>">
            <td><?= $i + 1 ?></td>
            <td><strong><?= e($d['name']) ?></strong> (<?= e($d['doctor_number']) ?>)</td>
            <td><?= e($d['phone']) ?></td>
            <td><?= e($d['consulting_room']) ?></td>
            <td><?= $upcoming ? e(date('D, j M Y', strtotime($d['next_visit_date']))) : 'Not scheduled' ?></td>
            <td><?= $upcoming ? e(fmt_time($d['next_visit_start'])) : '—' ?></td>
            <td><?= $upcoming ? e(round($d['next_visit_duration_mins'] / 60, 1) . ' hours') : '—' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<div class="summary"><strong>Visiting doctors:</strong> <?= count($doctors) ?></div>
</body>
</html>
