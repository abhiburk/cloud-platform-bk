<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Orchestration\Http\Controllers\OrderController;

Route::middleware('auth:sanctum')->prefix('orders')->name('orders.')->group(function (): void {
    Route::get('/', [OrderController::class, 'index'])->name('index');
    Route::post('/', [OrderController::class, 'store'])->middleware('idempotent')->name('store');
    Route::get('{order}', [OrderController::class, 'show'])->whereUuid('order')->name('show');
    Route::post('{order}/cancel', [OrderController::class, 'cancel'])->whereUuid('order')->middleware('idempotent')->name('cancel');
    Route::post('{order}/retry', [OrderController::class, 'retry'])->whereUuid('order')->middleware('idempotent')->name('retry');
});
