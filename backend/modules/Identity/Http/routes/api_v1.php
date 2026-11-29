<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\AccountController;
use Modules\Identity\Http\Controllers\AuthController;
use Modules\Identity\Http\Controllers\MeController;
use Modules\Identity\Http\Controllers\MemberController;
use Modules\Identity\Http\Controllers\SecurityController;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
Route::post('auth/mfa', [AuthController::class, 'mfa'])->middleware('throttle:login')->name('auth.mfa');
Route::middleware('throttle:account')->group(function (): void {
    Route::post('auth/forgot-password', [AccountController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('auth/reset-password', [AccountController::class, 'resetPassword'])->name('auth.reset-password');
    Route::post('auth/verify-email', [AccountController::class, 'verifyEmail'])->name('auth.verify-email');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('auth/confirm', [AuthController::class, 'confirm'])->middleware('throttle:login')->name('auth.confirm');
    Route::get('me/security', [SecurityController::class, 'show'])->name('me.security');
    Route::post('me/mfa/setup', [SecurityController::class, 'mfaSetup'])->name('me.mfa.setup');
    Route::post('me/mfa/enable', [SecurityController::class, 'mfaEnable'])->middleware('throttle:login')->name('me.mfa.enable');
    Route::delete('me/mfa', [SecurityController::class, 'mfaDisable'])->middleware('confirmed')->name('me.mfa.disable');
    Route::delete('me/sessions/{session}', [SecurityController::class, 'revokeSession'])->whereUuid('session')->name('me.sessions.revoke');
    Route::post('me/sessions/revoke-others', [SecurityController::class, 'revokeOtherSessions'])->name('me.sessions.revoke-others');
    Route::get('me/api-keys', [SecurityController::class, 'keys'])->name('me.api-keys.index');
    Route::post('me/api-keys', [SecurityController::class, 'createKey'])->middleware(['confirmed', 'throttle:account'])->name('me.api-keys.store');
    Route::delete('me/api-keys/{key}', [SecurityController::class, 'revokeKey'])->whereUuid('key')->name('me.api-keys.destroy');
    Route::get('me/api-keys/{key}/requests', [SecurityController::class, 'keyRequests'])->whereUuid('key')->name('me.api-keys.requests');
    Route::get('me', MeController::class)->name('me');
    Route::patch('me', [AccountController::class, 'update'])->name('me.update');
    Route::put('me/password', [AccountController::class, 'changePassword'])->middleware('throttle:account')->name('me.password');
    Route::post('me/verification', [AccountController::class, 'resendVerification'])->middleware('throttle:account')->name('me.verification');
    Route::get('customers/{customer}/members', [MemberController::class, 'index'])->whereUuid('customer')->name('customers.members.index');
    Route::post('customers/{customer}/members', [MemberController::class, 'store'])->whereUuid('customer')->middleware(['idempotent', 'throttle:account'])->name('customers.members.store');
    Route::patch('customers/{customer}/members/{member}', [MemberController::class, 'update'])->whereUuid(['customer', 'member'])->name('customers.members.update');
    Route::delete('customers/{customer}/members/{member}', [MemberController::class, 'destroy'])->whereUuid(['customer', 'member'])->name('customers.members.destroy');
});
