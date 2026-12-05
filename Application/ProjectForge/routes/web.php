<?php

use App\Http\Controllers\GitAuthorityController;
use App\Http\Controllers\IdentityController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name'), 'identityEnabled' => (bool) config('identity.enabled')]))->name('home');

if (config('identity.enabled')) {
    Route::get('/workspace', [IdentityController::class, 'workspace'])->middleware('throttle:60,1,forge-workspace')->name('workspace');
    if (config('git_authority.enabled')) {
        Route::post('/identity/git-credentials', [GitAuthorityController::class, 'store'])->middleware('throttle:10,1,git-credential-issue');
        Route::delete('/identity/git-credentials/{credential}', [GitAuthorityController::class, 'destroy'])->middleware('throttle:20,1,git-credential-revoke');
    }
    Route::get('/identity/start', [IdentityController::class, 'start'])->middleware('throttle:20,1,forge-start');
    Route::get('/identity/callback', [IdentityController::class, 'callback'])->middleware('throttle:20,1,forge-callback');
    Route::get('/identity/session', [IdentityController::class, 'session'])->middleware('throttle:60,1,forge-session');
    Route::post('/identity/logout', [IdentityController::class, 'logout'])->middleware('throttle:20,1,forge-logout');
}
