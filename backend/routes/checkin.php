<?php
/**
 * Check-in (FR-CHK). Owner: Grace.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\CheckInController;
use App\Core\Auth;

$router->post('/appointments/{id}/check-in', [CheckInController::class, 'store'], [Auth::ROLE_ATTENDANT]);
