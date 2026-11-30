<?php

use App\Http\Controllers\AccountInvitationController;
use App\Http\Controllers\ActivateAccountController;
use App\Http\Middleware\ProtectIdentityResponses;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name')]))->name('home');

Route::middleware(ProtectIdentityResponses::class)->group(function () {
    Route::get('/admin/invitations', [AccountInvitationController::class, 'create'])->name('invitations.create');
    Route::post('/admin/invitations', [AccountInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');
    Route::get('/activate', [ActivateAccountController::class, 'create'])->name('activation.create');
    Route::post('/activate', [ActivateAccountController::class, 'store'])->middleware('throttle:10,1')->name('activation.store');
});
