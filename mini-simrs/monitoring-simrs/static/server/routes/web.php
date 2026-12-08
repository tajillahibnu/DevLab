<?php

use Modules\License\Controllers\ActivationController;
use Modules\Management\Controllers\MenuController;
use Modules\Management\Controllers\RoleController;
use Modules\Auth\Controllers\AuthController;
use Modules\Client\Controllers\ClientGatewayController;
use Modules\Dashboard\Controllers\DashboardController;
use Modules\Client\Controllers\InstallationController;
use Modules\Billing\Controllers\OrderController;
use Modules\Client\Controllers\OrganizationController;
use Modules\Billing\Controllers\PackageController;
use Modules\Auth\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')->group(function () {
    Route::get('/csrf-token', [AuthController::class, 'csrfToken']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');

    // Endpoints konsumsi mesin simrs-client & verifikasi kunci publik
    Route::prefix('client')->group(function () {
        Route::get('/public-keys', [ClientGatewayController::class, 'publicKeys']);
        Route::post('/claim', [ClientGatewayController::class, 'claim']);
        Route::post('/deduct-encounter', [ClientGatewayController::class, 'deductEncounter']);
    });

    Route::middleware('auth:web')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/switch-role', [AuthController::class, 'switchRole']);
        Route::get('/menus', [MenuController::class, 'myMenus']);
        Route::get('/rbac/roles', [DashboardController::class, 'roles']);

        Route::prefix('management')->middleware('permission:rbac.manage')->group(function () {
            Route::get('/menus', [MenuController::class, 'index']);
            Route::post('/menus', [MenuController::class, 'store']);
            Route::patch('/menus/{menu}', [MenuController::class, 'update']);
            Route::delete('/menus/{menu}', [MenuController::class, 'destroy']);

            Route::get('/roles', [RoleController::class, 'index']);
            Route::post('/roles', [RoleController::class, 'store']);
            Route::patch('/roles/{role}', [RoleController::class, 'update']);
            Route::post('/users/{user}/roles', [RoleController::class, 'syncUserRoles']);
        });
        Route::get('/dashboard/overview', [DashboardController::class, 'overview'])
            ->middleware('permission:dashboard.view');

        // Users & RBAC
        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view');
        Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.manage');
        Route::patch('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.manage');

        // Organizations (Klinik & Rumah Sakit)
        Route::get('/organizations', [OrganizationController::class, 'index'])->middleware('permission:organizations.view');
        Route::post('/organizations', [OrganizationController::class, 'store'])->middleware('permission:organizations.manage');
        Route::patch('/organizations/{organization}', [OrganizationController::class, 'update'])->middleware('permission:organizations.manage');

        // Installations (Server Lokal SIMRS Client)
        Route::get('/installations', [InstallationController::class, 'index'])->middleware('permission:installations.view');
        Route::post('/installations', [InstallationController::class, 'store'])->middleware('permission:installations.manage');
        Route::patch('/installations/{installation}', [InstallationController::class, 'update'])->middleware('permission:installations.hardware');
        Route::post('/installations/{installation}/rotate-token', [InstallationController::class, 'rotateApiToken'])->middleware('permission:installations.manage');

        // Packages
        Route::get('/packages', [PackageController::class, 'index'])->middleware('permission:packages.view');
        Route::post('/packages', [PackageController::class, 'store'])->middleware('permission:packages.manage');
        Route::patch('/packages/{package}', [PackageController::class, 'update'])->middleware('permission:packages.manage');

        // Orders & Payment Verification
        Route::get('/orders', [OrderController::class, 'index'])->middleware('permission:orders.view');
        Route::post('/orders', [OrderController::class, 'store'])->middleware('permission:orders.create');
        Route::post('/orders/{order}/verify', [OrderController::class, 'verify'])->middleware('permission:orders.verify');

        // Activations, Signing Keys, Balance Ledgers & Audit Logs
        Route::get('/activations', [ActivationController::class, 'index'])->middleware('permission:activations.view');
        Route::post('/activations/issue', [ActivationController::class, 'issue'])->middleware('permission:activations.issue');
        Route::post('/activations/{activation}/revoke', [ActivationController::class, 'revoke'])->middleware('permission:activations.revoke');
        Route::get('/balance-ledgers', [ActivationController::class, 'ledgers'])->middleware('permission:ledgers.view');
        Route::get('/signing-keys', [ActivationController::class, 'signingKeys'])->middleware('permission:signing_keys.view');
        Route::post('/signing-keys/rotate', [ActivationController::class, 'rotateSigningKey'])->middleware('permission:signing_keys.rotate');
        Route::get('/audit-logs', [ActivationController::class, 'auditLogs'])->middleware('permission:audit_logs.view');
    });
});
