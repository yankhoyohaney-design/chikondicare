<?php
/**
 * Patients (FR-PAT). Owner: Grace.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\PatientController as P;
use App\Core\Auth;

$H = Auth::ROLE_ATTENDANT;
$R = Auth::ROLE_RECEPTIONIST;
$M = Auth::ROLE_ADMIN;
$D = Auth::ROLE_DOCTOR;


$router->get('/patients',              [P::class, 'index'],       [$H, $R, $M]);
$router->post('/patients',             [P::class, 'store'],       [$H, $M]);
$router->get('/patients/form-options', [P::class, 'formOptions'], [$H, $M]);
$router->get('/patients/doctor.xlsx',  [P::class, 'doctorExcel'], [$D, $M]);

$router->get('/patients/{id}',         [P::class, 'show'],        [$H, $R, $M]);
$router->put('/patients/{id}',         [P::class, 'update'],      [$H, $M]);
