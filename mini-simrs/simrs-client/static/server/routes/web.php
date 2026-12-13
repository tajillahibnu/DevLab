<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Controllers\AuthController;
use Modules\Billing\Controllers\BillingController;
use Modules\His\Controllers\ClinicalController;
use Modules\His\Controllers\ServiceCatalogController;
use Modules\Hris\Controllers\HrisController;
use Modules\Inventory\Controllers\InventoryController;
use Modules\License\Controllers\LicenseController;
use Modules\License\Controllers\PrintController;
use Modules\Template\Controllers\MenuController;
use Modules\Template\Controllers\RoleController;
use Modules\Pharmacy\Controllers\PharmacyController;
use Modules\Queue\Controllers\QueueController;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')->group(function () {
    Route::get('/csrf-token', [AuthController::class, 'csrfToken']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');

    // Public LAN endpoints for Kiosk, Display & Floorplan plugins
    Route::prefix('public')->group(function () {
        Route::get('/board', [QueueController::class, 'publicBoard']);
        Route::post('/kiosk-lookup', [QueueController::class, 'publicKioskLookup']);
        Route::post('/kiosk-verify', [QueueController::class, 'publicKioskVerify']);
        Route::post('/kiosk-take', [QueueController::class, 'publicKioskTake']);
    });

    Route::middleware('auth:web')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/switch-role', [AuthController::class, 'switchRole']);
        Route::get('/menus', [MenuController::class, 'myMenus']);
        Route::get('/rbac/roles', [AuthController::class, 'roles']);

        // Dynamic Menu, Directory, Role & Permission Management (Superadmin / rbac.manage)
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

        // Print Gate & License Status (readable by authenticated staff)
        Route::get('/license/status', [LicenseController::class, 'status']);
        Route::get('/print/eligibility', [PrintController::class, 'eligibility']);
        Route::post('/print/document', [PrintController::class, 'printDocument'])
            ->middleware('permission:print.execute');

        // License & Activation Management
        Route::prefix('license')->middleware('permission:license.manage')->group(function () {
            Route::patch('/config', [LicenseController::class, 'updateConfig']);
            Route::get('/request-code', [LicenseController::class, 'requestCode']);
            Route::post('/activate-offline', [LicenseController::class, 'applyOfflineSecret']);
            Route::post('/claim-online', [LicenseController::class, 'claimOnline']);
            Route::post('/sync-outbox', [LicenseController::class, 'syncOutbox']);
            Route::get('/ledgers', [LicenseController::class, 'ledgers']);
        });

        // Antrian & Reservasi
        Route::get('/queues', [QueueController::class, 'index'])->middleware('permission:queue.manage');
        Route::post('/queues', [QueueController::class, 'take'])->middleware('permission:queue.manage');
        Route::patch('/queues/{queue}/status', [QueueController::class, 'updateStatus'])->middleware('permission:queue.manage');
        Route::get('/reservations', [QueueController::class, 'reservations'])->middleware('permission:queue.manage');
        Route::post('/reservations', [QueueController::class, 'storeReservation'])->middleware('permission:queue.manage');
        Route::post('/reservations/{reservation}/check-in', [QueueController::class, 'checkInReservation'])->middleware('permission:queue.manage');
        Route::post('/reservations/{reservation}/cancel', [QueueController::class, 'cancelReservation'])->middleware('permission:queue.manage');

        // Pasien & Rawat Jalan (Encounter + Asesmen Awal + SOAP)
        Route::get('/patients', [ClinicalController::class, 'patients'])->middleware('permission:rajal.view');
        Route::post('/patients', [ClinicalController::class, 'storePatient'])->middleware('permission:patients.manage');
        Route::patch('/patients/{patient}', [ClinicalController::class, 'updatePatient'])->middleware('permission:patients.manage');
        Route::delete('/patients/{patient}', [ClinicalController::class, 'destroyPatient'])->middleware('permission:patients.manage');
        Route::get('/encounters', [ClinicalController::class, 'encounters'])->middleware('permission:rajal.view');
        Route::post('/encounters', [ClinicalController::class, 'storeEncounter'])->middleware('permission:patients.manage');
        Route::post('/encounters/{encounter}/assessment', [ClinicalController::class, 'saveInitialAssessment'])->middleware('permission:rajal.soap');
        Route::post('/encounters/{encounter}/soap', [ClinicalController::class, 'saveSoap'])->middleware('permission:rajal.soap');
        Route::post('/encounters/{encounter}/services', [ServiceCatalogController::class, 'orderForEncounter'])->middleware('permission:rajal.soap');

        // Master Layanan, Tindakan & Penunjang (Lab / Radiologi)
        Route::get('/services', [ServiceCatalogController::class, 'index'])->middleware('permission:rajal.view');
        Route::post('/services', [ServiceCatalogController::class, 'store'])->middleware('permission:hris.manage');
        Route::patch('/services/{service}', [ServiceCatalogController::class, 'update'])->middleware('permission:hris.manage');
        Route::post('/encounter-services/{encounterService}/complete', [ServiceCatalogController::class, 'completeOrder'])->middleware('permission:rajal.soap');

        // Farmasi (Telaah 7 Benar, Racikan, FEFO/FIFO Dispense)
        Route::get('/prescriptions', [PharmacyController::class, 'index'])->middleware('permission:rajal.view');
        Route::post('/prescriptions', [PharmacyController::class, 'store'])->middleware('permission:rajal.soap');
        Route::post('/prescriptions/{prescription}/verify', [PharmacyController::class, 'verify'])->middleware('permission:pharmacy.dispense');
        Route::post('/prescriptions/{prescription}/dispense', [PharmacyController::class, 'dispense'])->middleware('permission:pharmacy.dispense');

        // Inventaris (Batch, ED, Kebijakan Dinamis Farmasi)
        Route::get('/inventory', [InventoryController::class, 'index'])->middleware('permission:rajal.view');
        Route::patch('/inventory/policy', [InventoryController::class, 'updatePolicy'])->middleware('permission:inventory.manage');
        Route::post('/inventory/items', [InventoryController::class, 'store'])->middleware('permission:inventory.manage');
        Route::post('/inventory/items/{item}/batches', [InventoryController::class, 'receiveBatch'])->middleware('permission:inventory.manage');
        Route::post('/inventory/items/{item}/adjust', [InventoryController::class, 'adjust'])->middleware('permission:inventory.manage');

        // Billing & Asuransi (Potong Langsung & Reimburse + Cicilan)
        Route::get('/invoices', [BillingController::class, 'index'])->middleware('permission:billing.manage');
        Route::post('/insurers', [BillingController::class, 'storeInsurer'])->middleware('permission:billing.manage');
        Route::post('/invoices/generate', [BillingController::class, 'generate'])->middleware('permission:billing.manage');
        Route::post('/invoices/{invoice}/pay', [BillingController::class, 'pay'])->middleware('permission:billing.manage');
        Route::post('/invoices/{invoice}/settle-claim', [BillingController::class, 'settleClaim'])->middleware('permission:billing.manage');

        // HRIS (Unit, Pegawai, STR/SIP, Shift, Jadwal Praktik, Absensi, Akun RS)
        Route::get('/hris', [HrisController::class, 'overview'])->middleware('permission:rajal.view');
        Route::get('/hris/practicing-doctors', [HrisController::class, 'practicingDoctors'])->middleware('permission:rajal.view');
        Route::patch('/hris/facility', [HrisController::class, 'updateFacility'])->middleware('permission:hris.manage');
        Route::post('/hris/units', [HrisController::class, 'storeUnit'])->middleware('permission:hris.manage');
        Route::patch('/hris/units/{unit}', [HrisController::class, 'updateUnit'])->middleware('permission:hris.manage');
        Route::post('/hris/rooms', [HrisController::class, 'storeRoom'])->middleware('permission:hris.manage');
        Route::post('/hris/queue-channels', [HrisController::class, 'storeQueueChannel'])->middleware('permission:hris.manage');
        Route::post('/hris/staff', [HrisController::class, 'storeStaff'])->middleware('permission:hris.manage');
        Route::post('/hris/staff/bulk-delete', [HrisController::class, 'bulkDestroyStaff'])->middleware('permission:hris.manage');
        Route::patch('/hris/staff/{staff}', [HrisController::class, 'updateStaff'])->middleware('permission:hris.manage');
        Route::delete('/hris/staff/{staff}', [HrisController::class, 'destroyStaff'])->middleware('permission:hris.manage');
        Route::post('/hris/shifts', [HrisController::class, 'storeShift'])->middleware('permission:hris.manage');
        Route::post('/hris/schedules', [HrisController::class, 'storeSchedule'])->middleware('permission:hris.manage');
        Route::delete('/hris/schedules/{schedule}', [HrisController::class, 'destroySchedule'])->middleware('permission:hris.manage');
        Route::post('/hris/attendances/check-in', [HrisController::class, 'checkIn'])->middleware('permission:hris.manage');
        Route::post('/hris/attendances/{attendance}/check-out', [HrisController::class, 'checkOut'])->middleware('permission:hris.manage');
        Route::post('/hris/users', [HrisController::class, 'storeUser'])->middleware('permission:hris.manage');
    });
});
