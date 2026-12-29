<?php
declare(strict_types=1);

namespace App\Reports;

use App\Core\View;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Turns a view in views/reports/ into a PDF and sends it to the browser.
 * Shared by every PDF report in the system:
 *
 *   Pdf::stream('reports/payment_receipt', ['payment' => $p], 'receipt-RCT-0001.pdf');
 */
final class Pdf
{
    /**
     * @param string $view        template under /views (no layout is applied)
     * @param bool   $download    true = "Save as" dialog, false = open in the browser's PDF viewer
     */
    public static function stream(string $view, array $data, string $filename, string $orientation = 'portrait', bool $download = false, string $paper = 'A4'): never
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);        // never fetch external URLs (security)
        $options->set('defaultFont', 'DejaVu Sans');    // supports all characters, e.g. "–" and "·"
        $options->setChroot(BASE_PATH . '/public');     // only local files under /public may be embedded

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(View::partial($view, $data), 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        // Page numbers on every page
        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(
            $canvas->get_width() - 90, $canvas->get_height() - 28,
            'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.45, 0.5, 0.5]
        );

        $dompdf->stream(self::safeName($filename), ['Attachment' => $download]);
        exit;
    }

    private static function safeName(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
    }
}
