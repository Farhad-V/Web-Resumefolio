<?php

use App\Http\Controllers\IdentityController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name')]))->name('home');

if (config('identity.enabled')) {
    Route::get('/identity/start', [IdentityController::class, 'start'])->middleware('throttle:20,1,forge-start');
    Route::get('/identity/callback', [IdentityController::class, 'callback'])->middleware('throttle:20,1,forge-callback');
    Route::get('/identity/session', [IdentityController::class, 'session'])->middleware('throttle:60,1,forge-session');
    Route::post('/identity/logout', [IdentityController::class, 'logout'])->middleware('throttle:20,1,forge-logout');
}
