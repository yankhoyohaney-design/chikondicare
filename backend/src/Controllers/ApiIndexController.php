<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Router;

/**
 * GET /api - a self-describing list of every endpoint, its method and who may call it.
 * Handy for testing and for showing examiners the whole API at once.
 */
final class ApiIndexController extends ApiController
{
    public function index(): array
    {
        return [
            'name'      => 'ChikondiCare REST API',
            'version'   => 1,
            'endpoints' => Router::$current?->endpoints() ?? [],
        ];
    }
}
