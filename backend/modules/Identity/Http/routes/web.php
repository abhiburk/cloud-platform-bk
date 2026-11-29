<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\SsoController;

// SSO sign-in (browser navigation, needs the web session); under /api so the web server routes it to the backend.
Route::prefix('api/v1/auth/sso/{provider}')->where(['provider' => '[a-z0-9-]{1,50}'])->middleware('throttle:30,1')->group(function (): void {
    Route::get('redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('callback', [SsoController::class, 'callback'])->name('sso.callback');
});
