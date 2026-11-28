<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Operations\Http\Controllers\OperationController;

Route::middleware('auth:sanctum')->get('operations/{operation}', [OperationController::class, 'show'])->whereUuid('operation')->name('operations.show');
