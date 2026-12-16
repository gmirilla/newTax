<?php

use App\Http\Controllers\Internal\MetricsController;
use App\Http\Middleware\MetricsTokenMiddleware;
use Illuminate\Support\Facades\Route;

// Machine-to-machine only: no session or cookies. Throttle runs first so token guessing is limited.
Route::middleware(['throttle:30,1', MetricsTokenMiddleware::class])
    ->prefix('internal/metrics')
    ->name('internal.metrics.')
    ->group(function () {
        Route::get('/daily',  [MetricsController::class, 'daily'])->name('daily');
        Route::get('/alerts', [MetricsController::class, 'alerts'])->name('alerts');
    });
