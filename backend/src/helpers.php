<?php
/**
 * Small formatting helpers used by the PDF report templates (views/reports).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fmt_date(?string $date): string
{
    return $date ? date('d M Y', strtotime($date)) : '';
}

function fmt_datetime(?string $dt): string
{
    return $dt ? date('d M Y, H:i', strtotime($dt)) : '';
}

function money(float|string|null $amount): string
{
    return 'MK ' . number_format((float) $amount, 2);
}

function fmt_time(?string $time): string
{
    return $time ? substr($time, 0, 5) : '';
}
