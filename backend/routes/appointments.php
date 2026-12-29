<?php
/**
 * Appointments (FR-APP). Owner: Yankho.
 * Literal paths (/today, /daily ...) are listed before {id}; {id} only matches numbers anyway.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\AppointmentController as A;
use App\Core\Auth;

$R = Auth::ROLE_RECEPTIONIST;
$H = Auth::ROLE_ATTENDANT;
$M = Auth::ROLE_ADMIN;
$D = Auth::ROLE_DOCTOR;

$router->get('/appointments',                   [A::class, 'index'],        [$R, $M, $D]);
$router->post('/appointments',                  [A::class, 'store'],        [$R]);
$router->get('/appointments/patient-lookup',    [A::class, 'findPatient'],  [$R]);
$router->get('/appointments/availability',      [A::class, 'availability'], [$R]);
$router->get('/appointments/today',             [A::class, 'today'],        [$H, $R, $M]);
$router->get('/appointments/daily',             [A::class, 'daily'],        [$R, $M, $D]);
$router->get('/appointments/daily.pdf',         [A::class, 'dailyPdf'],     [$R, $M, $D]);
$router->get('/appointments/daily.xlsx',        [A::class, 'dailyExcel'],   [$R, $M, $D]);
$router->get('/appointments/{id}',              [A::class, 'show'],         [$R, $M, $D]);
$router->get('/appointments/{id}/confirmation.pdf', [A::class, 'confirmationPdf'], [$R, $M]);
$router->post('/appointments/{id}/reschedule',  [A::class, 'reschedule'],   [$R]);
$router->post('/appointments/{id}/cancellation',[A::class, 'cancel'],       [$R]);
