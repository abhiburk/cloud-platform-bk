<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\PortalConfigController;

Route::get('portal/config', PortalConfigController::class)->name('portal.config');
