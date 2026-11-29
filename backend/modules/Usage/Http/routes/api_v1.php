<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Usage\Http\Controllers\UsageAlertController;
use Modules\Usage\Http\Controllers\UsageController;

Route::middleware('auth:sanctum')->get('resources/{resource}/usage', [UsageController::class, 'resource'])->whereUuid('resource')->name('resources.usage');
Route::middleware('auth:sanctum')->get('customers/{customer}/usage', [UsageController::class, 'customer'])->whereUuid('customer')->name('customers.usage');
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('customers/{customer}/usage-alerts', [UsageAlertController::class, 'index'])->whereUuid('customer')->name('customers.usage-alerts.index');
    Route::post('customers/{customer}/usage-alerts', [UsageAlertController::class, 'store'])->whereUuid('customer')->name('customers.usage-alerts.store');
    Route::delete('customers/{customer}/usage-alerts/{alert}', [UsageAlertController::class, 'destroy'])->whereUuid(['customer', 'alert'])->name('customers.usage-alerts.destroy');
});
