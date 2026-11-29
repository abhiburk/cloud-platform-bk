<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Orchestration\Http\Controllers\OrderController;
use Modules\Orchestration\Http\Controllers\QuotaController;

Route::middleware('auth:sanctum')->prefix('orders')->name('orders.')->group(function (): void {
    Route::get('/', [OrderController::class, 'index'])->name('index');
    Route::post('/', [OrderController::class, 'store'])->middleware('idempotent')->name('store');
    Route::get('{order}', [OrderController::class, 'show'])->whereUuid('order')->name('show');
    Route::post('{order}/cancel', [OrderController::class, 'cancel'])->whereUuid('order')->middleware('idempotent')->name('cancel');
    Route::post('{order}/retry', [OrderController::class, 'retry'])->whereUuid('order')->middleware('idempotent')->name('retry');
});

Route::middleware('auth:sanctum')->get('customers/{customer}/quotas', [QuotaController::class, 'index'])->whereUuid('customer')->name('customers.quotas');
