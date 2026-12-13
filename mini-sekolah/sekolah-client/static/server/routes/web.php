<?php

use Illuminate\Support\Facades\Route;
use Modules\Academic\Controllers\AcademicController;
use Modules\Academic\Controllers\ExamController;
use Modules\Academic\Controllers\PublicPortalController;
use Modules\Academic\Controllers\ServiceCatalogController;
use Modules\Auth\Controllers\AuthController;
use Modules\Billing\Controllers\BillingController;
use Modules\Hris\Controllers\HrisController;
use Modules\Inventory\Controllers\InventoryController;
use Modules\License\Controllers\LicenseController;
use Modules\License\Controllers\PrintController;
use Modules\Queue\Controllers\QueueController;
use Modules\Template\Controllers\MenuController;
use Modules\Template\Controllers\RoleController;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')->group(function () {
    Route::get('/csrf-token', [AuthController::class, 'csrfToken']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');

    // Public LAN endpoints for Website Profil Sekolah (plugins/kiosk), Ujian Online Siswa (plugins/display) & Board
    Route::prefix('public')->group(function () {
        Route::get('/board', [QueueController::class, 'publicBoard']);
        Route::get('/school-profile', [PublicPortalController::class, 'schoolProfile']);
        Route::post('/ppdb-inquiry', [PublicPortalController::class, 'ppdbInquiry']);
        Route::get('/exams', [PublicPortalController::class, 'exams']);
        Route::get('/exams/lookup', [PublicPortalController::class, 'examLookup']);
        Route::post('/exams/login', [PublicPortalController::class, 'examLogin']);
        Route::post('/exams/attempts/{attemptCode}/answer', [PublicPortalController::class, 'saveExamAnswer']);
        Route::post('/exams/attempts/{attemptCode}/advance', [PublicPortalController::class, 'advanceExamQuestion']);
        Route::post('/exams/attempts/{attemptCode}/submit', [PublicPortalController::class, 'submitExam']);
        Route::get('/exams/attempts/{attemptCode}/leaderboard', [PublicPortalController::class, 'examLeaderboard']);
        Route::get('/question-media/{filename}', [ExamController::class, 'serveQuestionMedia'])->where('filename', '[A-Za-z0-9._-]+');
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

        // Print Gate & License Status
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

        // Antrian TU, PPDB & Janji Temu Wali Murid
        Route::get('/queues', [QueueController::class, 'index'])->middleware('permission:queue.manage');
        Route::post('/queues', [QueueController::class, 'take'])->middleware('permission:queue.manage');
        Route::patch('/queues/{queue}/status', [QueueController::class, 'updateStatus'])->middleware('permission:queue.manage');
        Route::get('/reservations', [QueueController::class, 'reservations'])->middleware('permission:queue.manage');
        Route::post('/reservations', [QueueController::class, 'storeReservation'])->middleware('permission:queue.manage');
        Route::post('/reservations/{reservation}/check-in', [QueueController::class, 'checkInReservation'])->middleware('permission:queue.manage');
        Route::post('/reservations/{reservation}/cancel', [QueueController::class, 'cancelReservation'])->middleware('permission:queue.manage');

        // Kesiswaan & Akademik (Siswa, Kelas, KBM, Nilai/Rapor, BK)
        Route::get('/students', [AcademicController::class, 'students'])->middleware('permission:academic.view');
        Route::post('/students', [AcademicController::class, 'storeStudent'])->middleware('permission:students.manage');
        Route::patch('/students/{student}', [AcademicController::class, 'updateStudent'])->middleware('permission:students.manage');
        Route::delete('/students/{student}', [AcademicController::class, 'destroyStudent'])->middleware('permission:students.manage');
        Route::post('/students/enroll', [AcademicController::class, 'enrollStudent'])->middleware('permission:students.manage');

        Route::get('/academic/overview', [AcademicController::class, 'overview'])->middleware('permission:academic.view');
        Route::post('/academic/classrooms', [AcademicController::class, 'storeClassroom'])->middleware('permission:students.manage');
        Route::post('/academic/subjects', [AcademicController::class, 'storeSubject'])->middleware('permission:academic.grade');
        Route::post('/academic/sessions', [AcademicController::class, 'storeClassSession'])->middleware('permission:academic.grade');
        Route::post('/academic/assessments', [AcademicController::class, 'storeAssessment'])->middleware('permission:academic.grade');
        Route::post('/academic/counseling-notes', [AcademicController::class, 'storeCounselingNote'])->middleware('permission:academic.grade');
        Route::get('/academic/question-bank', [ExamController::class, 'questionBank'])->middleware('permission:academic.view');
        Route::post('/academic/question-bank', [ExamController::class, 'storeBankQuestion'])->middleware('permission:academic.grade');
        Route::post('/academic/question-media', [ExamController::class, 'uploadQuestionMedia'])->middleware('permission:academic.grade');
        Route::patch('/academic/question-bank/{question}', [ExamController::class, 'updateBankQuestion'])->middleware('permission:academic.grade');
        Route::delete('/academic/question-bank/{question}', [ExamController::class, 'destroyBankQuestion'])->middleware('permission:academic.grade');

        Route::get('/academic/exams', [ExamController::class, 'exams'])->middleware('permission:academic.view');
        Route::post('/academic/exams', [ExamController::class, 'storeExam'])->middleware('permission:academic.grade');
        Route::patch('/academic/exams/{exam}', [ExamController::class, 'updateExam'])->middleware('permission:academic.grade');
        Route::delete('/academic/exams/{exam}', [ExamController::class, 'destroyExam'])->middleware('permission:academic.grade');
        Route::post('/academic/exams/{exam}/items', [ExamController::class, 'attachQuestion'])->middleware('permission:academic.grade');
        Route::put('/academic/exams/{exam}/builder-sync', [ExamController::class, 'syncBuilder'])->middleware('permission:academic.grade');
        Route::post('/academic/exams/{exam}/equalize-points', [ExamController::class, 'equalizePoints'])->middleware('permission:academic.grade');
        Route::patch('/academic/exams/{exam}/items/{item}', [ExamController::class, 'updateExamItem'])->middleware('permission:academic.grade');
        Route::delete('/academic/exams/{exam}/items/{item}', [ExamController::class, 'detachQuestion'])->middleware('permission:academic.grade');
        Route::get('/academic/exams/{exam}/attempts', [ExamController::class, 'attempts'])->middleware('permission:academic.view');
        Route::get('/academic/exams/{exam}/analysis', [ExamController::class, 'analysis'])->middleware('permission:academic.view');
        Route::post('/academic/exam-attempts/{attempt}/grade-essays', [ExamController::class, 'gradeEssays'])->middleware('permission:academic.grade');
        Route::post('/academic/exams/{exam}/sync-assessments', [ExamController::class, 'syncAssessments'])->middleware('permission:academic.grade');

        // Master Layanan Akademik, Surat & Ekstrakurikuler
        Route::get('/services', [ServiceCatalogController::class, 'index'])->middleware('permission:academic.view');
        Route::post('/services', [ServiceCatalogController::class, 'store'])->middleware('permission:hris.manage');
        Route::patch('/services/{service}', [ServiceCatalogController::class, 'update'])->middleware('permission:hris.manage');
        Route::post('/services/requests', [ServiceCatalogController::class, 'requestService'])->middleware('permission:academic.view');
        Route::post('/services/requests/{serviceRequest}/complete', [ServiceCatalogController::class, 'completeRequest'])->middleware('permission:academic.grade');

        // Sarpras & Perpustakaan Sekolah
        Route::get('/inventory', [InventoryController::class, 'index'])->middleware('permission:academic.view');
        Route::post('/inventory/items', [InventoryController::class, 'store'])->middleware('permission:inventory.manage');
        Route::post('/inventory/items/{item}/batches', [InventoryController::class, 'receiveBatch'])->middleware('permission:inventory.manage');
        Route::post('/inventory/items/{item}/adjust', [InventoryController::class, 'adjust'])->middleware('permission:inventory.manage');

        // Keuangan Sekolah & SPP (Mandiri, BOS, Beasiswa PIP, Yayasan)
        Route::get('/invoices', [BillingController::class, 'index'])->middleware('permission:billing.manage');
        Route::post('/funding-sources', [BillingController::class, 'storeFundingSource'])->middleware('permission:billing.manage');
        Route::post('/invoices/generate', [BillingController::class, 'generate'])->middleware('permission:billing.manage');
        Route::post('/invoices/{invoice}/pay', [BillingController::class, 'pay'])->middleware('permission:billing.manage');
        Route::post('/invoices/{invoice}/settle-claim', [BillingController::class, 'settleClaim'])->middleware('permission:billing.manage');

        // HRIS Sekolah (Unit/Jurusan, Ruang Kelas/Lab, Guru & Tendik, Shift, Jadwal Mengajar, Presensi)
        Route::get('/hris', [HrisController::class, 'overview'])->middleware('permission:academic.view');
        Route::get('/hris/teaching-today', [HrisController::class, 'teachingToday'])->middleware('permission:academic.view');
        Route::patch('/hris/school', [HrisController::class, 'updateSchool'])->middleware('permission:hris.manage');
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
