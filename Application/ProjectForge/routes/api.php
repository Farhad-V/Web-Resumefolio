<?php

use App\Http\Controllers\GitAuthorityController;
use App\Http\Controllers\GitBrokerController;
use App\Http\Controllers\GitStorageController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\IssueApiController;
use App\Http\Controllers\IssueCreateController;
use App\Http\Controllers\IssueUpdateController;
use App\Http\Controllers\RepositoryApiController;
use Illuminate\Support\Facades\Route;

if (config('identity.enabled')) {
    Route::patch('/v1/repositories/{repository}/issues/{issue}', [IssueUpdateController::class, 'update'])->middleware('throttle:60,1,forge-issue-write');
    Route::post('/v1/repositories/{repository}/issues', [IssueCreateController::class, 'store'])->middleware('throttle:60,1,forge-issue-write');
    Route::get('/v1/repositories/{repository}/issues', [IssueApiController::class, 'index'])->middleware('throttle:60,1,forge-issue-read');
    Route::get('/v1/repositories', [RepositoryApiController::class, 'index'])->middleware('throttle:60,1,forge-repository-read');
    Route::get('/v1/repositories/{repository}/files', [RepositoryApiController::class, 'files'])->middleware('throttle:60,1,forge-repository-read');
    Route::get('/v1/repositories/{repository}/history', [RepositoryApiController::class, 'history'])->middleware('throttle:60,1,forge-repository-read');
    if (config('git_authority.enabled')) {
        if (config('git_broker.enabled')) {
            Route::post('/git/broker/admit', [GitBrokerController::class, 'admit'])->middleware('throttle:120,1,git-broker');
            Route::post('/git/broker/finish', [GitBrokerController::class, 'finish'])->middleware('throttle:120,1,git-broker');
        }
        Route::post('/git/storage', [GitStorageController::class, 'handle'])->middleware('throttle:120,1,git-storage');
        Route::post('/git/authorize', [GitAuthorityController::class, 'authorize'])->middleware('throttle:120,1,git-authority');
    }
    Route::get('/identity', [IdentityController::class, 'api'])->middleware('throttle:60,1,forge-api');
}
