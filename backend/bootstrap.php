<?php
/**
 * Application bootstrap: loaded by every entry point (public/index.php, bin/*.php).
 */
declare(strict_types=1);

define('BASE_PATH', __DIR__);

// ---- Autoloading -----------------------------------------------------
// Composer's autoloader if installed (needed for Dompdf / PhpSpreadsheet),
// otherwise a minimal PSR-4 loader so the core still runs.
if (is_file(BASE_PATH . '/vendor/autoload.php')) {
    require BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $file = BASE_PATH . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    });
}

require BASE_PATH . '/src/helpers.php';

use App\Core\Config;

// ---- Configuration ---------------------------------------------------
$configFile = BASE_PATH . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Missing config/config.php - copy config/config.example.php to config/config.php and edit it.');
}
Config::load(require $configFile);

date_default_timezone_set(Config::get('app.timezone', 'Africa/Blantyre'));

// ---- Error display ---------------------------------------------------
if (Config::get('app.debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}
