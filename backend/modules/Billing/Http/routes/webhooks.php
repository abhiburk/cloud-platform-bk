<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\CloudBillWebhookController;

Route::post('webhooks/cloudbill', CloudBillWebhookController::class)->middleware('throttle:600,1')->name('webhooks.cloudbill');
