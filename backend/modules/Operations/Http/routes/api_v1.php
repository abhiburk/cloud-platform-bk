<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Operations\Http\Controllers\OperationController;
use Modules\Operations\Http\Controllers\ResourceController;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('operations/{operation}', [OperationController::class, 'show'])->whereUuid('operation')->name('operations.show');

    Route::prefix('resources')->name('resources.')->group(function (): void {
        Route::get('/', [ResourceController::class, 'index'])->name('index');
        Route::get('{resource}', [ResourceController::class, 'show'])->whereUuid('resource')->name('show');
        Route::post('{resource}/actions', [ResourceController::class, 'action'])->whereUuid('resource')->middleware('idempotent')->name('action');
        Route::get('{resource}/operations', [ResourceController::class, 'operations'])->whereUuid('resource')->name('operations');
    });
});
