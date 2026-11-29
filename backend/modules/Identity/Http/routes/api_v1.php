<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\AccountController;
use Modules\Identity\Http\Controllers\AuthController;
use Modules\Identity\Http\Controllers\MeController;
use Modules\Identity\Http\Controllers\MemberController;
use Modules\Identity\Http\Controllers\NotificationController;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
Route::middleware('throttle:account')->group(function (): void {
    Route::post('auth/forgot-password', [AccountController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('auth/reset-password', [AccountController::class, 'resetPassword'])->name('auth.reset-password');
    Route::post('auth/verify-email', [AccountController::class, 'verifyEmail'])->name('auth.verify-email');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('me', MeController::class)->name('me');
    Route::patch('me', [AccountController::class, 'update'])->name('me.update');
    Route::put('me/password', [AccountController::class, 'changePassword'])->middleware('throttle:account')->name('me.password');
    Route::post('me/verification', [AccountController::class, 'resendVerification'])->middleware('throttle:account')->name('me.verification');
    Route::get('customers/{customer}/members', [MemberController::class, 'index'])->whereUuid('customer')->name('customers.members.index');
    Route::post('customers/{customer}/members', [MemberController::class, 'store'])->whereUuid('customer')->middleware(['idempotent', 'throttle:account'])->name('customers.members.store');
    Route::patch('customers/{customer}/members/{member}', [MemberController::class, 'update'])->whereUuid(['customer', 'member'])->name('customers.members.update');
    Route::delete('customers/{customer}/members/{member}', [MemberController::class, 'destroy'])->whereUuid(['customer', 'member'])->name('customers.members.destroy');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
});
