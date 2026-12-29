<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Renders a PHP template to a string. The API itself returns JSON; templates
 * are only used server-side to lay out the PDF reports (views/reports/*).
 *
 *   $html = View::partial('reports/payment_receipt_pdf', ['pay' => $pay]);
 */
final class View
{
    public static function partial(string $view, array $data = []): string
    {
        $file = BASE_PATH . '/views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template not found: $view");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
