<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Usage\Http\Controllers\UsageController;

Route::middleware('auth:sanctum')->get('resources/{resource}/usage', [UsageController::class, 'resource'])->whereUuid('resource')->name('resources.usage');
Route::middleware('auth:sanctum')->get('customers/{customer}/usage', [UsageController::class, 'customer'])->whereUuid('customer')->name('customers.usage');
