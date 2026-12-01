<?php

use App\Http\Controllers\IdentityController;
use Illuminate\Support\Facades\Route;

if (config('identity.enabled')) {
    Route::get('/identity/account-status/{subject}', [IdentityController::class, 'accountStatus'])->middleware('throttle:120,1,identity-account-status');
    Route::post('/identity/token', [IdentityController::class, 'token'])->middleware('throttle:20,1,identity-token');
    Route::get('/identity/user-info', [IdentityController::class, 'userInfo'])->middleware('throttle:60,1,identity-user-info');
    Route::get('/identity/status/{subject}', [IdentityController::class, 'status'])->middleware('throttle:120,1,identity-status-subject');
    Route::post('/identity/actor-token', [IdentityController::class, 'actorToken'])->middleware('throttle:20,1,identity-actor-token');
}
