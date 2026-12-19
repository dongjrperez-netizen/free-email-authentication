<?php

use Dong\FreeEmailAuth\Http\Controllers\VerifyLoginCodeController;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => config('free-email-auth.routes.prefix', 'login/verify'),
    'middleware' => config('free-email-auth.routes.middleware', ['web']),
    'as' => 'free-email-auth.',
], function () {
    Route::get('/', [VerifyLoginCodeController::class, 'show'])->name('show');
    Route::post('/', [VerifyLoginCodeController::class, 'verify'])->name('verify');
    Route::post('/resend', [VerifyLoginCodeController::class, 'resend'])->name('resend');
    Route::post('/cancel', [VerifyLoginCodeController::class, 'cancel'])->name('cancel');
});
