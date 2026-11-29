<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\TlsAskController;

// No tenant (Caddy asks before any certificate exists); exposed only on Caddy's internal listener.
Route::get('internal/tls-ask', TlsAskController::class)->middleware('throttle:120,1')->name('internal.tls-ask');
