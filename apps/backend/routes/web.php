<?php

use App\Modules\Admin\Http\Controllers\AccessAdminController;
use App\Modules\Admin\Http\Controllers\AdminAuthController;
use App\Modules\Admin\Http\Controllers\AgendaAdminController;
use App\Modules\Admin\Http\Controllers\AttendanceAdminController;
use App\Modules\Admin\Http\Controllers\DashboardController;
use App\Modules\Admin\Http\Controllers\FollowUpAdminController;
use App\Modules\Admin\Http\Controllers\IssueAdminController;
use App\Modules\Admin\Http\Controllers\OpportunityAdminController;
use App\Modules\Admin\Http\Controllers\PassportAdminController;
use App\Modules\Admin\Http\Controllers\ProgramAdminController;
use App\Modules\Admin\Http\Controllers\RegistrationAdminController;
use App\Modules\Admin\Http\Controllers\ReportAdminController;
use App\Modules\Admin\Http\Controllers\ReviewAdminController;
use App\Modules\Admin\Http\Middleware\AdminSecurityHeaders;
use Illuminate\Support\Facades\Route;

/*
| Admin Center (Blueprint §14) — Inertia + React, session Laravel terpisah + MFA wajib.
| Backend tidak melayani halaman publik (portal ada di Next.js).
*/
Route::prefix('admin')->name('admin.')->middleware(AdminSecurityHeaders::class)->group(function () {
    Route::middleware('guest:staff')->group(function () {
        Route::get('masuk', [AdminAuthController::class, 'showLogin'])->name('login');
        Route::post('masuk', [AdminAuthController::class, 'login'])->middleware('throttle:20,1');
    });

    // Atur sandi dari undangan (token di fragment, dikonsumsi via POST).
    Route::get('atur-sandi', [AdminAuthController::class, 'showSetPassword'])->name('password');
    Route::post('atur-sandi', [AdminAuthController::class, 'setPassword'])->middleware('throttle:10,1');

    Route::middleware('staff:pending-mfa')->group(function () {
        Route::get('mfa', [AdminAuthController::class, 'showMfa'])->name('mfa');
        Route::post('mfa', [AdminAuthController::class, 'confirmMfa'])->middleware('throttle:20,1');
        Route::post('keluar', [AdminAuthController::class, 'logout'])->name('logout');
    });

    Route::middleware('staff')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        // Operasi (E07-b) — otorisasi ter-scope di controller/action, mutasi diaudit.
        Route::get('kehadiran', [AttendanceAdminController::class, 'index'])->name('attendance');
        Route::post('kehadiran', [AttendanceAdminController::class, 'store'])->middleware('throttle:120,1');
        Route::get('review', [ReviewAdminController::class, 'index'])->name('review');
        Route::post('review', [ReviewAdminController::class, 'decide'])->middleware('throttle:120,1');
        Route::get('program', [ProgramAdminController::class, 'index'])->name('programs');
        Route::put('program/{id}', [ProgramAdminController::class, 'updateProgram']);
        Route::put('lab/{id}', [ProgramAdminController::class, 'updateLab']);
        Route::post('program/{id}/agenda', [AgendaAdminController::class, 'store']);
        Route::put('agenda/{id}', [AgendaAdminController::class, 'update']);
        Route::delete('agenda/{id}', [AgendaAdminController::class, 'destroy']);
        Route::get('registrasi', [RegistrationAdminController::class, 'index'])->name('registrations');
        Route::get('paspor', [PassportAdminController::class, 'index'])->name('passports');
        Route::post('paspor/stempel/{id}/cabut', [PassportAdminController::class, 'revoke'])->middleware('throttle:60,1');
        Route::get('registrasi/ekspor', [RegistrationAdminController::class, 'export'])->middleware('throttle:10,1')->name('registrations.export');
        Route::post('registrasi/{id}/batal', [RegistrationAdminController::class, 'cancel'])->middleware('throttle:60,1');
        Route::post('lab/{id}/promosi', [RegistrationAdminController::class, 'promote'])->middleware('throttle:30,1');
        Route::get('tindak-lanjut', [FollowUpAdminController::class, 'index'])->name('followups');
        Route::put('tindak-lanjut/{id}/pic', [FollowUpAdminController::class, 'assign'])->middleware('throttle:120,1');

        // Laporan KPI/VOP (E07-c) — agregat saja; ekspor diaudit & dibatasi.
        Route::get('laporan', [ReportAdminController::class, 'index'])->name('reports');
        Route::get('laporan/ekspor', [ReportAdminController::class, 'export'])->middleware('throttle:10,1')->name('reports.export');

        // Opportunity Inventory, Issue & Action Log, Access & Privacy (E07-d).
        Route::get('peluang', [OpportunityAdminController::class, 'index'])->name('opportunities');
        Route::post('peluang', [OpportunityAdminController::class, 'store']);
        Route::put('peluang/{id}', [OpportunityAdminController::class, 'update']);
        Route::post('peluang/{id}/status', [OpportunityAdminController::class, 'transition']);
        Route::get('isu', [IssueAdminController::class, 'index'])->name('issues');
        Route::post('isu', [IssueAdminController::class, 'store']);
        Route::put('isu/{id}', [IssueAdminController::class, 'update']);
        Route::get('akses', [AccessAdminController::class, 'index'])->name('access');
        Route::post('akses/role', [AccessAdminController::class, 'assign'])->middleware('throttle:30,1');
        Route::delete('akses/role/{id}', [AccessAdminController::class, 'revoke']);
        Route::post('akses/mfa-reset/{userId}', [AccessAdminController::class, 'resetMfa'])->middleware('throttle:10,1');
        Route::post('akses/penghapusan/{id}/proses', [AccessAdminController::class, 'processDeletion'])->middleware('throttle:10,1');
        Route::post('akses/penghapusan/{id}/tolak', [AccessAdminController::class, 'rejectDeletion'])->middleware('throttle:10,1');
    });
});
