<?php

declare(strict_types=1);

use App\Support\Http\Controllers\ApiIndexController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1 (api-standards.md). Module endpoints live in app/Modules/<Module>/routes/api_v1.php and are
| mounted by ModuleServiceProvider. Unknown paths answer a 404 problem (ProblemDetailsRenderer).
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/', ApiIndexController::class)->name('index');
});
