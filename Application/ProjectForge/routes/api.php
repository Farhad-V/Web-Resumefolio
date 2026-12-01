<?php

use App\Http\Controllers\GitAuthorityController;
use App\Http\Controllers\GitStorageController;
use App\Http\Controllers\IdentityController;
use Illuminate\Support\Facades\Route;

if (config('identity.enabled')) {
    if (config('git_authority.enabled')) {
        Route::post('/git/storage', [GitStorageController::class, 'handle'])->middleware('throttle:120,1,git-storage');
        Route::post('/git/authorize', [GitAuthorityController::class, 'authorize'])->middleware('throttle:120,1,git-authority');
    }
    Route::get('/identity', [IdentityController::class, 'api'])->middleware('throttle:60,1,forge-api');
}
