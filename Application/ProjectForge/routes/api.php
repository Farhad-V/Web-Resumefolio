<?php

use App\Http\Controllers\IdentityController;
use Illuminate\Support\Facades\Route;

if (config('identity.enabled')) {
    Route::get('/identity', [IdentityController::class, 'api'])->middleware('throttle:60,1,forge-api');
}
