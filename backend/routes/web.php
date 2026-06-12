<?php

use App\Http\Controllers\MetricsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Prometheus metrics (PRD §22). Token-guarded via METRICS_TOKEN when set.
Route::get('/metrics', MetricsController::class);
