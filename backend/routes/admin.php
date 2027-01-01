<?php
/**
 * Administration (FR-ADM): staff, doctors, medicines, fees, clinic settings. Owner: Sharon.
 *
 * @var \App\Core\Router $router
 */

use App\Controllers\Admin\DoctorController;
use App\Controllers\Admin\FeeController;
use App\Controllers\Admin\MedicineController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\StaffController;
use App\Core\Auth;

$A = [Auth::ROLE_ADMIN];

$router->get('/staff',                      [StaffController::class, 'index'],         $A);
$router->post('/staff',                     [StaffController::class, 'store'],         $A);
$router->get('/staff/roles',                [StaffController::class, 'roles'],         $A);
$router->get('/staff/{id}',                 [StaffController::class, 'show'],          $A);
$router->put('/staff/{id}',                 [StaffController::class, 'update'],        $A);
$router->patch('/staff/{id}/status',        [StaffController::class, 'setStatus'],     $A);
$router->post('/staff/{id}/password-reset', [StaffController::class, 'resetPassword'], $A);
$router->post('/staff/{id}/unlock',         [StaffController::class, 'unlock'],        $A);
$router->delete('/staff/{id}',              [StaffController::class, 'destroy'],       $A);

$router->get('/doctors/active',             [DoctorController::class, 'active'],       []);   // drop-downs for any staff
$router->get('/doctors/visiting-schedule.pdf', [DoctorController::class, 'visitingSchedulePdf'], [Auth::ROLE_ADMIN, Auth::ROLE_RECEPTIONIST]);
$router->get('/doctors',                    [DoctorController::class, 'index'],        $A);
$router->post('/doctors',                   [DoctorController::class, 'store'],        $A);
$router->get('/doctors/{id}',               [DoctorController::class, 'show'],         $A);
$router->put('/doctors/{id}',               [DoctorController::class, 'update'],       $A);
$router->patch('/doctors/{id}/status',      [DoctorController::class, 'setStatus'],    $A);
$router->delete('/doctors/{id}',            [DoctorController::class, 'destroy'],      $A);
$router->post('/doctors/{id}/unavailability',              [DoctorController::class, 'addAway'],    $A);
$router->delete('/doctors/{id}/unavailability/{away_id}',  [DoctorController::class, 'deleteAway'], $A);

$router->get('/medicines',                  [MedicineController::class, 'index'],      $A);
$router->post('/medicines',                 [MedicineController::class, 'store'],      $A);
$router->get('/medicines/{id}',             [MedicineController::class, 'show'],       $A);
$router->put('/medicines/{id}',             [MedicineController::class, 'update'],     $A);
$router->patch('/medicines/{id}/status',    [MedicineController::class, 'setStatus'],  $A);
$router->delete('/medicines/{id}',          [MedicineController::class, 'destroy'],    $A);

$router->get('/fees',                       [FeeController::class, 'index'],           $A);
$router->post('/fees',                      [FeeController::class, 'store'],           $A);
$router->delete('/fees/{id}',               [FeeController::class, 'destroy'],         $A);

$router->get('/settings',                   [SettingsController::class, 'show'],        $A);
$router->put('/settings',                   [SettingsController::class, 'update'],      $A);
$router->post('/settings/display-key',      [SettingsController::class, 'newDisplayKey'], $A);
