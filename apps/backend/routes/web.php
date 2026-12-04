<?php

use App\Modules\Admin\Http\Controllers\AdminAuthController;
use App\Modules\Admin\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

/*
| Admin Center (Blueprint §14) — Inertia + React, session Laravel terpisah + MFA wajib.
| Backend tidak melayani halaman publik (portal ada di Next.js).
*/
Route::prefix('admin')->name('admin.')->group(function () {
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
    });
});
