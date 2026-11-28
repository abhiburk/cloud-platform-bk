<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Compute\Http\Controllers\InstanceController;

Route::middleware('auth:sanctum')->prefix('compute/instances')->name('compute.instances.')->group(function (): void {
    Route::get('/', [InstanceController::class, 'index'])->name('index');
    Route::get('{instance}', [InstanceController::class, 'show'])->whereUuid('instance')->name('show');
    Route::post('{instance}/actions', [InstanceController::class, 'action'])->whereUuid('instance')->middleware('idempotent')->name('action');
    Route::get('{instance}/operations', [InstanceController::class, 'operations'])->whereUuid('instance')->name('operations');
    Route::get('{instance}/sizes', [InstanceController::class, 'sizes'])->whereUuid('instance')->name('sizes');
});
