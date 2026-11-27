<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Shared\Http\Controllers\ApiIndexController;

/*
| Mounted under /api/v1 by ModuleServiceProvider. Unknown paths answer a 404 problem (ProblemDetailsRenderer).
*/

Route::get('/', ApiIndexController::class)->name('index');
