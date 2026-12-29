<?php
/**
 * Payments (FR-PAY). Owner: Grace.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\PaymentController as P;
use App\Core\Auth;

$H = Auth::ROLE_ATTENDANT;
$M = Auth::ROLE_ADMIN;

$router->get('/payments',                  [P::class, 'index'],      [$H, $M]);
$router->post('/payments',                 [P::class, 'store'],      [$H]);
$router->get('/payments/pending',          [P::class, 'pending'],    [$H]);
$router->get('/payments/new',              [P::class, 'form'],       [$H]);
$router->get('/payments/{id}',             [P::class, 'show'],       [$H, $M]);
$router->get('/payments/{id}/receipt.pdf', [P::class, 'receiptPdf'], [$H, $M]);
