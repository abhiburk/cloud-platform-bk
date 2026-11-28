<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\CatalogController;

Route::middleware('auth:sanctum')->prefix('catalog')->name('catalog.')->group(function (): void {
    Route::get('locations', [CatalogController::class, 'locations'])->name('locations');
    Route::get('offerings', [CatalogController::class, 'offerings'])->name('offerings');
    Route::get('images', [CatalogController::class, 'images'])->name('images');
});
