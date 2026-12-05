<?php

use App\Modules\ActionPlan\Http\Controllers\ActionPlanController;
use App\Modules\Catalog\Http\Controllers\PublicCatalogController;
use App\Modules\FollowUp\Http\Controllers\FollowUpController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\DeletionRequestController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\UnsubscribeController;
use App\Modules\Identity\Http\Middleware\VerifyBffRequest;
use App\Modules\Opportunity\Http\Controllers\OpportunityController;
use App\Modules\Participation\Http\Controllers\AssessmentController;
use App\Modules\Passport\Http\Controllers\PassportController;
use App\Modules\Registration\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;

/*
| API v1 (Blueprint §12). Prefix `api/v1` diatur di bootstrap/app.php.
| Endpoint ber-sesi hanya untuk BFF Next.js (X-BFF-Auth); browser tidak memanggilnya langsung.
*/

// Publik, read-only, hanya konten published (AC01).
Route::middleware('throttle:public-read')->group(function () {
    Route::get('products/{slug}', [PublicCatalogController::class, 'product']);
    Route::get('programs/{slug}', [PublicCatalogController::class, 'program']);
    Route::get('programs/{slug}/labs', [PublicCatalogController::class, 'labs']);
    Route::get('programs/{slug}/agenda', [PublicCatalogController::class, 'agenda']);
    Route::get('auth/config', [AuthController::class, 'config']);
    Route::get('programs/{slug}/opportunities', [OpportunityController::class, 'index']);
});

// Berhenti menerima pengingat tindak lanjut tanpa login (RFC 8058) — hanya BFF.
Route::middleware([VerifyBffRequest::class, 'throttle:auth-verify'])->post('unsubscribe/follow-up', [UnsubscribeController::class, 'followUp']);

// Autentikasi — hanya BFF.
Route::middleware([VerifyBffRequest::class])->prefix('auth')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('password/forgot', [AuthController::class, 'forgotPassword']);
    });
    Route::middleware('throttle:auth-verify')->group(function () {
        Route::post('verify-email', [AuthController::class, 'verifyEmail']);
        Route::post('password/reset', [AuthController::class, 'resetPassword']);
    });
    Route::post('logout', [AuthController::class, 'logout']);
});

// Registrasi publik — hanya lewat BFF (CSRF, IP klien), throttle, Idempotency-Key wajib (§12).
Route::middleware([VerifyBffRequest::class, 'throttle:registration', 'idempotency:required'])
    ->post('programs/{slug}/registrations', [RegistrationController::class, 'submit'])
    ->where('slug', '[a-z0-9-]{1,60}');

// Data milik pengguna yang masuk — BFF + sesi peserta (AC06).
Route::middleware([VerifyBffRequest::class, 'auth:participant'])->prefix('me')->group(function () {
    Route::get('/', [MeController::class, 'show']);
    Route::get('consents', [MeController::class, 'consents']);
    Route::post('consents', [MeController::class, 'grantConsent']);
    Route::post('consents/{purpose}/withdraw', [MeController::class, 'withdrawConsent']);

    // Permintaan penghapusan data (ADR-019) — diproses super admin sebagai anonimisasi.
    Route::get('deletion-request', [DeletionRequestController::class, 'show']);
    Route::post('deletion-request', [DeletionRequestController::class, 'store'])->middleware('throttle:5,1');
    Route::post('password', [MeController::class, 'setPassword'])->middleware('throttle:auth');

    Route::get('registrations', [RegistrationController::class, 'index']);
    Route::post('registrations/{id}/cancel', [RegistrationController::class, 'cancel'])->middleware('idempotency:required');
    Route::get('registrations/{id}/joining-info', [RegistrationController::class, 'joiningInfo']);

    // Opportunity Check-In — asesmen sukarela (D2 §A, §12).
    Route::get('registrations/{id}/assessment', [AssessmentController::class, 'show']);
    Route::post('registrations/{id}/assessments', [AssessmentController::class, 'store'])->middleware(['idempotency', 'throttle:20,1']);

    // Digital Passport (E05). Tidak ada endpoint stempel — stempel hanya dari domain event (AC07).
    Route::get('passports', [PassportController::class, 'index']);
    Route::get('passports/{id}', [PassportController::class, 'show']);
    Route::get('passports/{id}/missions', [PassportController::class, 'missions']);
    Route::put('passports/{id}/path', [PassportController::class, 'selectPath'])->middleware('idempotency');

    // My Next Step & tindak lanjut (E06, AC08/AC11).
    Route::get('passports/{id}/action-plans', [ActionPlanController::class, 'index']);
    Route::post('passports/{id}/action-plans', [ActionPlanController::class, 'store'])->middleware('idempotency');
    Route::post('action-plans/{id}/progress', [ActionPlanController::class, 'progress'])->middleware('idempotency');
    Route::get('passports/{id}/follow-ups', [FollowUpController::class, 'index']);
    Route::post('follow-ups/{id}/responses', [FollowUpController::class, 'respond'])->middleware('idempotency');
});
