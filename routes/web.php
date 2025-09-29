<?php

use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

    // Telegram routes
    Route::prefix('telegram')->name('telegram.')->group(function () {
        Route::get('/', [TelegramController::class, 'index'])->name('index');
        Route::post('/start-auth', [TelegramController::class, 'startAuth'])->name('start-auth');
        Route::post('/send-phone', [TelegramController::class, 'sendPhone'])->name('send-phone');
        Route::post('/verify-code', [TelegramController::class, 'verifyCode'])->name('verify-code');
        Route::post('/verify-2fa', [TelegramController::class, 'verify2FA'])->name('verify-2fa');
        Route::post('/refresh-channels', [TelegramController::class, 'refreshChannels'])->name('refresh-channels');
        Route::post('/check-channel', [TelegramController::class, 'checkChannel'])->name('check-channel');
        Route::post('/search-channels', [TelegramController::class, 'searchChannels'])->name('search-channels');
        Route::post('/join-channel', [TelegramController::class, 'joinChannel'])->name('join-channel');
        Route::post('/get-channel-messages', [TelegramController::class, 'getChannelMessages'])->name('get-channel-messages');
        Route::delete('/disconnect', [TelegramController::class, 'disconnect'])->name('disconnect');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
