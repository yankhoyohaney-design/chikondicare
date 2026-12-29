<?php
/**
 * Consultations, prescriptions and medical records (FR-CON). Owner: Isaac.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\ConsultationController as C;
use App\Core\Auth;

$D = Auth::ROLE_DOCTOR;
$M = Auth::ROLE_ADMIN;

$router->get('/consultations/queue',             [C::class, 'queue'],      [$D]);
$router->get('/consultations/new',               [C::class, 'form'],       [$D]);
$router->post('/consultations',                  [C::class, 'store'],      [$D]);
$router->post('/appointments/{id}/call',         [C::class, 'call'],       [$D]);
$router->get('/records',                         [C::class, 'myPatients'], [$D]);
$router->get('/records/{id}',                    [C::class, 'record'],     [$D, $M]);
$router->get('/records/{id}/prescriptions.pdf',  [C::class, 'recordPdf'],  [$D, $M]);
