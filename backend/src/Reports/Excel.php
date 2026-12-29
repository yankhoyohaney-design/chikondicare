<?php
declare(strict_types=1);

namespace App\Reports;

use App\Models\ClinicSetting;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Builds a clean, consistently styled .xlsx table report and downloads it.
 * Shared by every Excel report:
 *
 *   Excel::download('Daily appointment list', ['Doctor: Dr X', 'Date: ...'],
 *                   ['Time', 'Patient no.', ...], $rows, 'daily.xlsx', ['Total' => 12]);
 */
final class Excel
{
    private const BRAND = '0F766E';

    /**
     * @param string[]           $meta     lines printed under the title
     * @param string[]           $headings column headings
     * @param array<int, array>  $rows     each row = list of cell values in heading order
     * @param array<string, int|string> $summary label => value lines printed under the table
     */
    public static function download(string $title, array $meta, array $headings, array $rows, string $filename, array $summary = []): never
    {
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr($title, 0, 31));
        $book->getProperties()
             ->setCreator(ClinicSetting::clinicName())
             ->setTitle($title);

        $lastCol = self::col(count($headings));

        // Title block
        $sheet->setCellValue('A1', ClinicSetting::clinicName());
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::BRAND);

        $sheet->setCellValue('A2', $title);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);

        $r = 3;
        foreach ($meta as $line) {
            $sheet->setCellValue("A$r", $line);
            $sheet->mergeCells("A$r:{$lastCol}$r");
            $sheet->getStyle("A$r")->getFont()->getColor()->setRGB('555555');
            $r++;
        }
        $r++;

        // Header row
        $headerRow = $r;
        $sheet->fromArray($headings, null, "A$headerRow");
        $sheet->getStyle("A$headerRow:{$lastCol}$headerRow")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::BRAND]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(20);

        // Data rows (explicitly as strings where they look like numbers but aren't, e.g. phone numbers)
        $r = $headerRow + 1;
        foreach ($rows as $row) {
            $c = 1;
            foreach ($row as $value) {
                $cell = self::col($c) . $r;
                if (is_string($value) && preg_match('/^[0+]\d+$/', $value)) {
                    $sheet->setCellValueExplicit($cell, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
                $c++;
            }
            if (($r - $headerRow) % 2 === 0) {
                $sheet->getStyle("A$r:{$lastCol}$r")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F7F6');
            }
            $r++;
        }
        if (!$rows) {
            $sheet->setCellValue("A$r", 'No records.');
            $sheet->mergeCells("A$r:{$lastCol}$r");
            $sheet->getStyle("A$r")->getFont()->setItalic(true);
            $r++;
        }
        $lastDataRow = $r - 1;

        $sheet->getStyle("A$headerRow:{$lastCol}$lastDataRow")->getBorders()->getAllBorders()
              ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D5DEDC');

        // Summary
        if ($summary) {
            $r++;
            foreach ($summary as $label => $value) {
                $sheet->setCellValue("A$r", $label);
                $sheet->setCellValue("B$r", $value);
                $sheet->getStyle("A$r")->getFont()->setBold(true);
                $r++;
            }
        }

        $r++;
        $sheet->setCellValue("A$r", 'Generated ' . date('d M Y, H:i'));
        $sheet->getStyle("A$r")->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('888888');

        foreach (range(1, count($headings)) as $i) {
            $sheet->getColumnDimension(self::col($i))->setAutoSize(true);
        }
        $sheet->freezePane('A' . ($headerRow + 1));
        $sheet->setAutoFilter("A$headerRow:{$lastCol}$lastDataRow");
        $sheet->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Cache-Control: max-age=0');

        (new Xlsx($book))->save('php://output');
        exit;
    }

    /** 1 -> A, 2 -> B ... */
    private static function col(int $n): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($n);
    }
}
