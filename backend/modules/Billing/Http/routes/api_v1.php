<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\CustomerBillingController;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('customers/{customer}/billing', [CustomerBillingController::class, 'show'])->whereUuid('customer')->name('customers.billing');
    Route::get('customers/{customer}/invoices/{invoice}/pdf', [CustomerBillingController::class, 'pdf'])->whereUuid('customer')->where('invoice', '[A-Za-z0-9-]{1,64}')->name('customers.invoices.pdf');
});
