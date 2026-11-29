<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\PortalAssetController;
use Modules\Platform\Http\Controllers\PortalConfigController;

Route::get('portal/config', PortalConfigController::class)->name('portal.config');
Route::get('portal/assets/{kind}/{sha}', PortalAssetController::class)
    ->whereIn('kind', ['logo_light', 'logo_dark', 'favicon', 'login_image'])->where('sha', '[0-9a-f]{64}')->name('portal.assets');
