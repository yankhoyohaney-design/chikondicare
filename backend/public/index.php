<?php
/**
 * ChikondiCare REST API - the backend's single entry point.
 *
 * Every request to /backend/public/api/... arrives here (see .htaccess),
 * is matched by the Router and answered in JSON. The frontend
 * (/frontend) is a separate set of HTML/CSS/JS files that only talks to
 * the backend through these endpoints.
 */
declare(strict_types=1);

// PHP's built-in dev server: let it serve real files directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Router;
use App\Core\Session;
use App\Core\ValidationException;

// Security headers: JSON only, never framed, never sniffed as HTML.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

Session::start();

$router = new Router();
$router->loadRouteFiles(BASE_PATH . '/routes');

try {
    \App\Core\Migrator::run();   // applies any pending database changes after an update
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
} catch (ValidationException $e) {
    respondError(422, $e->getMessage(), 'validation', $e->errors);
} catch (HttpException $e) {
    respondError($e->status, $e->getMessage(), $e->errorCode);
} catch (\Throwable $e) {
    error_log((string) $e);
    $message = Config::get('app.debug')
        ? get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
        : 'An unexpected error occurred. Please try again.';
    respondError(500, $message, 'server_error');
}

/** Every error has the same JSON shape: {"error": "...", "code": "...", "errors": {...}} */
function respondError(int $status, string $message, ?string $code = null, ?array $errors = null): void
{
    if (headers_sent()) {
        return;   // a file download had already started
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $body = ['error' => $message, 'code' => $code ?? 'http_' . $status];
    if ($errors !== null) {
        $body['errors'] = $errors;
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
}
