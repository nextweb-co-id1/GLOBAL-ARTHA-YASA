<?php

use App\Http\Controllers\Asm\MessageController;
use Illuminate\Support\Facades\Route;

// Komunikasi (ASM): percakapan dari Master. Dimuat di dalam grup panel ASM
// (prefix 'asm', nama 'asm.', middleware auth + role:asm). Route statis sebelum {thread}.
Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
Route::get('/messages/unread-count', [MessageController::class, 'unreadCount'])->name('messages.unread-count');
Route::get('/messages/attachments/{attachment}', [MessageController::class, 'attachment'])->whereNumber('attachment')->name('messages.attachments');
Route::get('/messages/{thread}', [MessageController::class, 'show'])->whereNumber('thread')->name('messages.show');
Route::post('/messages/{thread}/reply', [MessageController::class, 'reply'])->whereNumber('thread')->name('messages.reply');
