<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Webhooks\Http\Controllers\WebhookController;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('customers/{customer}/webhook-endpoints', [WebhookController::class, 'index'])->whereUuid('customer')->name('customers.webhook-endpoints.index');
    Route::post('customers/{customer}/webhook-endpoints', [WebhookController::class, 'store'])->whereUuid('customer')->middleware('confirmed')->name('customers.webhook-endpoints.store');
    Route::patch('webhook-endpoints/{endpoint}', [WebhookController::class, 'update'])->whereUuid('endpoint')->name('webhook-endpoints.update');
    Route::post('webhook-endpoints/{endpoint}/rotate-secret', [WebhookController::class, 'rotate'])->whereUuid('endpoint')->middleware('confirmed')->name('webhook-endpoints.rotate');
    Route::post('webhook-endpoints/{endpoint}/test', [WebhookController::class, 'test'])->whereUuid('endpoint')->middleware('throttle:10,1')->name('webhook-endpoints.test');
    Route::delete('webhook-endpoints/{endpoint}', [WebhookController::class, 'destroy'])->whereUuid('endpoint')->name('webhook-endpoints.destroy');
    Route::get('webhook-endpoints/{endpoint}/deliveries', [WebhookController::class, 'deliveries'])->whereUuid('endpoint')->name('webhook-endpoints.deliveries');
    Route::post('webhook-deliveries/{delivery}/redeliver', [WebhookController::class, 'redeliver'])->whereUuid('delivery')->middleware('throttle:30,1')->name('webhook-deliveries.redeliver');
});
