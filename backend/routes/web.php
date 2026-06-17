<?php

use App\Http\Controllers\MetricsController;
use App\Http\Controllers\ReadinessController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Prometheus metrics (PRD §22). Fail-closed token outside local (see controller)
// + throttled. Also restrict at the network layer in production.
Route::get('/metrics', MetricsController::class)->middleware('throttle:30,1');

// Readiness probe: 200 only when Postgres + Redis are reachable (vs /up liveness).
Route::get('/readyz', ReadinessController::class);
