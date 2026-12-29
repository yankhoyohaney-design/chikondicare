<?php
/**
 * Core endpoints: login session, dashboard, search, waiting-room display, audit log. Owner: Yankho.
 * Each module has its own routes file so members don't edit the same file.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\AuditLogController;
use App\Controllers\DashboardController;
use App\Controllers\DisplayController;
use App\Controllers\SearchController;
use App\Controllers\SessionController;
use App\Core\Auth;

// Public
$router->get('/',            [\App\Controllers\ApiIndexController::class, 'index'], null);   // list of all endpoints
$router->get('/session',     [SessionController::class, 'show'],  null);   // who am I + CSRF token
$router->post('/session',    [SessionController::class, 'login'], null);   // log in
$router->get('/display',     [DisplayController::class, 'data'],  null);   // waiting-room screen (secret key)

// Any logged-in staff member
$router->delete('/session',         [SessionController::class, 'logout'],         []);
$router->put('/session/password',   [SessionController::class, 'changePassword'], []);
$router->put('/session/theme',      [SessionController::class, 'theme'],          []);
$router->get('/dashboard',          [DashboardController::class, 'index'],        []);
$router->get('/search/patients',    [SearchController::class, 'patients'],        []);

// Administrator only
$router->get('/audit-logs', [AuditLogController::class, 'index'], [Auth::ROLE_ADMIN]);
