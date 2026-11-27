<?php

declare(strict_types=1);

use App\Support\Health\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/up', [HealthController::class, 'live'])->name('health.live');
Route::get('/ready', [HealthController::class, 'ready'])->name('health.ready');
