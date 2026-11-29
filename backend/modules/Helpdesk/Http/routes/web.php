<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Helpdesk\Http\Controllers\StaffAttachmentController;

// Staff downloads from Provider Admin (session of the staff guard, support.view).
Route::get('admin/helpdesk/attachments/{attachment}', StaffAttachmentController::class)->whereUuid('attachment')->middleware('auth:staff')->name('helpdesk.staff-attachment');
