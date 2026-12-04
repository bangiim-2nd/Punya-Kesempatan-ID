<?php

use App\Modules\Catalog\Http\Controllers\PublicCatalogController;
use Illuminate\Support\Facades\Route;

/*
| API v1 (Blueprint §12). Prefix `api/v1` diatur di bootstrap/app.php.
| Browser tidak memanggil ini langsung untuk data pribadi — lewat BFF Next.js (E03).
*/

// Publik, read-only, hanya konten published (AC01).
Route::middleware('throttle:public-read')->group(function () {
    Route::get('products/{slug}', [PublicCatalogController::class, 'product']);
    Route::get('programs/{slug}', [PublicCatalogController::class, 'program']);
    Route::get('programs/{slug}/labs', [PublicCatalogController::class, 'labs']);
    Route::get('programs/{slug}/agenda', [PublicCatalogController::class, 'agenda']);
});
