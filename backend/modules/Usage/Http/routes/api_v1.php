<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Usage\Http\Controllers\UsageController;

Route::middleware('auth:sanctum')->get('resources/{resource}/usage', [UsageController::class, 'resource'])->whereUuid('resource')->name('resources.usage');
