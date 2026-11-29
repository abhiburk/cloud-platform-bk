<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Lifecycle\Http\Controllers\ResourceLifecycleController;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('resources/{resource}/history', [ResourceLifecycleController::class, 'history'])->whereUuid('resource')->name('resources.history');
    Route::put('resources/{resource}/protection', [ResourceLifecycleController::class, 'protection'])->whereUuid('resource')->name('resources.protection');
    Route::get('resources/{resource}/schedules', [ResourceLifecycleController::class, 'schedules'])->whereUuid('resource')->name('resources.schedules.index');
    Route::post('resources/{resource}/schedules', [ResourceLifecycleController::class, 'storeSchedule'])->whereUuid('resource')->middleware('idempotent')->name('resources.schedules.store');
    Route::patch('schedules/{schedule}', [ResourceLifecycleController::class, 'updateSchedule'])->whereUuid('schedule')->name('schedules.update');
    Route::delete('schedules/{schedule}', [ResourceLifecycleController::class, 'destroySchedule'])->whereUuid('schedule')->name('schedules.destroy');
});
