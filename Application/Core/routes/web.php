<?php

use App\Http\Controllers\AccountInvitationController;
use App\Http\Controllers\ActivateAccountController;
use App\Http\Controllers\ConfirmPasswordController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\SecondFactorController;
use App\Http\Middleware\CurrentAccountSession;
use App\Http\Middleware\LoginThrottle;
use App\Http\Middleware\ProtectIdentityResponses;
use App\Http\Middleware\RecentAuthentication;
use App\Http\Middleware\RequireSecondFactor;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name')]))->name('home');

Route::middleware(ProtectIdentityResponses::class)->group(function () {
    Route::get('/activate', [ActivateAccountController::class, 'create'])->name('activation.create');
    Route::post('/activate', [ActivateAccountController::class, 'store'])->middleware('throttle:10,1')->name('activation.store');
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware(LoginThrottle::class)->name('login.store');
        Route::get('/two-factor-challenge', [SecondFactorController::class, 'challenge'])->name('two-factor.login');
        Route::post('/two-factor-challenge', [SecondFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
    });
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/forgot-password', fn () => Inertia::render('AuthForm', ['mode' => 'forgot']))->name('password.request');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'request'])->middleware('throttle:recovery')->name('password.email');
    Route::get('/reset-password', fn () => Inertia::render('AuthForm', ['mode' => 'reset']))->name('password.reset');
    Route::post('/reset-password', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:recovery')->name('password.update');

    Route::middleware(['auth', CurrentAccountSession::class, RequireSecondFactor::class])->group(function () {
        Route::get('/workspace', fn (Request $request) => Inertia::render('Workspace', ['canInvite' => $request->user()->is_admin]))->name('workspace');
        Route::get('/user/confirm-password', fn () => Inertia::render('AuthForm', ['mode' => 'confirm']))->name('password.confirm');
        Route::post('/user/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.confirm.store');
        Route::middleware(RecentAuthentication::class)->group(function () {
            Route::get('/security/two-factor', [SecondFactorController::class, 'setup'])->name('two-factor.setup');
            Route::post('/user/two-factor-authentication', [SecondFactorController::class, 'enable'])->middleware('throttle:6,1')->name('two-factor.enable');
            Route::post('/user/confirmed-two-factor-authentication', [SecondFactorController::class, 'confirm'])->middleware('throttle:two-factor')->name('two-factor.confirm');
            Route::post('/user/two-factor-recovery-codes', [SecondFactorController::class, 'regenerate'])->middleware('throttle:6,1')->name('two-factor.recovery-codes');
            Route::delete('/user/two-factor-authentication', [SecondFactorController::class, 'disable'])->name('two-factor.disable');
        });
    });
    Route::middleware(['can:invite,'.User::class, CurrentAccountSession::class, RequireSecondFactor::class, RecentAuthentication::class])->group(function () {
        Route::get('/admin/invitations', [AccountInvitationController::class, 'create'])->name('invitations.create');
        Route::post('/admin/invitations', [AccountInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');
    });
});
