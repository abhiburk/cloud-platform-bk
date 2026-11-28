<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Customers\Http\Controllers\ContactController;
use Modules\Customers\Http\Controllers\CustomerController;
use Modules\Customers\Http\Controllers\ResellerController;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereUuid('customer')->name('customers.show');
    Route::patch('customers/{customer}', [CustomerController::class, 'update'])->whereUuid('customer')->middleware('idempotent')->name('customers.update');

    Route::get('customers/{customer}/contacts', [ContactController::class, 'index'])->whereUuid('customer')->name('customers.contacts.index');
    Route::post('customers/{customer}/contacts', [ContactController::class, 'store'])->whereUuid('customer')->middleware('idempotent')->name('customers.contacts.store');
    Route::patch('customers/{customer}/contacts/{contact}', [ContactController::class, 'update'])->whereUuid(['customer', 'contact'])->name('customers.contacts.update');
    Route::delete('customers/{customer}/contacts/{contact}', [ContactController::class, 'destroy'])->whereUuid(['customer', 'contact'])->name('customers.contacts.destroy');

    Route::get('resellers', [ResellerController::class, 'index'])->name('resellers.index');
    Route::get('resellers/{reseller}', [ResellerController::class, 'show'])->whereUuid('reseller')->name('resellers.show');
});
