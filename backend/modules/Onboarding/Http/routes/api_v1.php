<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Onboarding\Http\Controllers\OnboardingController;
use Modules\Onboarding\Http\Controllers\SignUpController;

/* Self-service sign-up and onboarding (Phase 14A v2, ADR-0039). */

Route::get('auth/signup-settings', [SignUpController::class, 'settings'])->name('auth.signup-settings');
Route::post('auth/register', [SignUpController::class, 'register'])->middleware(['throttle:account', 'throttle:10,60'])->name('auth.register');

Route::middleware('auth:sanctum')->prefix('onboarding')->name('onboarding.')->group(function (): void {
    Route::get('/', [OnboardingController::class, 'show'])->name('show');
    Route::post('account-type', [OnboardingController::class, 'accountType'])->name('account-type');
    Route::put('profile', [OnboardingController::class, 'profile'])->name('profile');
    Route::get('billing-options', [OnboardingController::class, 'billingOptions'])->name('billing-options');
    Route::post('billing', [OnboardingController::class, 'billing'])->middleware('throttle:20,1')->name('billing');
    Route::post('payment-model', [OnboardingController::class, 'paymentModel'])->name('payment-model');
    Route::post('top-up', [OnboardingController::class, 'topUp'])->middleware('throttle:20,1')->name('top-up');
});
