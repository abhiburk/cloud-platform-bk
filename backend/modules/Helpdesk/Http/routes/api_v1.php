<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Helpdesk\Http\Controllers\KnowledgeBaseController;
use Modules\Helpdesk\Http\Controllers\TicketController;

Route::get('kb/articles', [KnowledgeBaseController::class, 'index'])->middleware('throttle:120,1')->name('kb.index');
Route::get('kb/articles/{slug}', [KnowledgeBaseController::class, 'show'])->where('slug', '[a-z0-9-]{1,220}')->middleware('throttle:120,1')->name('kb.show');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('helpdesk/options', [TicketController::class, 'options'])->name('helpdesk.options');
    Route::get('customers/{customer}/tickets', [TicketController::class, 'index'])->whereUuid('customer')->name('customers.tickets.index');
    Route::post('customers/{customer}/tickets', [TicketController::class, 'store'])->whereUuid('customer')->middleware('throttle:20,1')->name('customers.tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereUuid('ticket')->name('tickets.show');
    Route::post('tickets/{ticket}/replies', [TicketController::class, 'reply'])->whereUuid('ticket')->middleware('throttle:60,1')->name('tickets.reply');
    Route::post('tickets/{ticket}/resolve', [TicketController::class, 'resolve'])->whereUuid('ticket')->name('tickets.resolve');
    Route::post('tickets/{ticket}/reopen', [TicketController::class, 'reopen'])->whereUuid('ticket')->name('tickets.reopen');
    Route::get('tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'attachment'])->whereUuid(['ticket', 'attachment'])->name('tickets.attachment');
});
