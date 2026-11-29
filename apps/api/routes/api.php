<?php

use App\Http\Controllers\Api\Public\SiteController;
use Illuminate\Support\Facades\Route;

// API pública: lida pelos sites em Astro. Contrato em docs/api/public-v1.yaml.
Route::prefix('public/v1')->middleware('throttle:public-api')->group(function () {
    Route::get('sites/{host}', SiteController::class)
        ->where('host', '[A-Za-z0-9.\-:]+')
        ->name('public.sites.show');
});
