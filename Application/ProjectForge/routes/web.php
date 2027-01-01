<?php

use App\Http\Controllers\BrowserIssueController;
use App\Http\Controllers\GitAuthorityController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\RepositoryCreateController;
use App\Http\Controllers\RepositoryMembershipController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name'), 'identityEnabled' => (bool) config('identity.enabled')]))->name('home');

if (config('identity.enabled')) {
    if (config('repository_provisioning.enabled')) {
        Route::post('/workspace/repositories', [RepositoryCreateController::class, 'store'])->middleware('throttle:20,1,forge-repository-create');
        Route::get('/workspace/repositories/{repository}/provisioning', [RepositoryCreateController::class, 'show'])->middleware('throttle:60,1,forge-repository-status');
    }
    Route::get('/workspace/repositories/{repository}/members', [RepositoryMembershipController::class, 'index'])
        ->middleware('throttle:60,1,forge-membership-read');
    Route::patch('/workspace/repositories/{repository}/members/{member}', [RepositoryMembershipController::class, 'update'])
        ->middleware('throttle:30,1,forge-membership-write');
    Route::get('/workspace/repositories/{repository}/issues', [BrowserIssueController::class, 'index'])
        ->middleware('throttle:60,1,forge-browser-issue-read');
    Route::get('/workspace/repositories/{repository}/issue-assignees', [BrowserIssueController::class, 'assignees'])
        ->middleware('throttle:60,1,forge-browser-issue-read');
    Route::post('/workspace/repositories/{repository}/issues', [BrowserIssueController::class, 'store'])
        ->middleware('throttle:60,1,forge-browser-issue-write');
    Route::patch('/workspace/repositories/{repository}/issues/{issue}', [BrowserIssueController::class, 'update'])
        ->middleware('throttle:60,1,forge-browser-issue-write');
    Route::get('/workspace/repositories/{repository}/content/{operation}', [IdentityController::class, 'repositoryContent'])
        ->whereIn('operation', ['files', 'history', 'refs'])
        ->middleware('throttle:60,1,forge-repository-content')
        ->name('workspace.repository.content');
    Route::get('/workspace/repositories/{repository}', [IdentityController::class, 'repositoryDetail'])->middleware('throttle:60,1,forge-repository-detail')->name('workspace.repository');
    Route::get('/workspace', [IdentityController::class, 'workspace'])->middleware('throttle:60,1,forge-workspace')->name('workspace');
    if (config('git_authority.enabled')) {
        Route::get('/identity/git-credentials', [GitAuthorityController::class, 'index'])->middleware('throttle:60,1,git-credential-list');
        Route::post('/identity/git-credentials', [GitAuthorityController::class, 'store'])->middleware('throttle:10,1,git-credential-issue');
        Route::delete('/identity/git-credentials/{credential}', [GitAuthorityController::class, 'destroy'])->middleware('throttle:20,1,git-credential-revoke');
    }
    Route::get('/identity/start', [IdentityController::class, 'start'])->middleware('throttle:20,1,forge-start');
    Route::get('/identity/callback', [IdentityController::class, 'callback'])->middleware('throttle:20,1,forge-callback');
    Route::get('/identity/session', [IdentityController::class, 'session'])->middleware('throttle:60,1,forge-session');
    Route::post('/identity/logout', [IdentityController::class, 'logout'])->middleware('throttle:20,1,forge-logout');
}
