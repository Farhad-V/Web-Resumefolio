<?php

use App\Http\Controllers\AccountAdministrationController;
use App\Http\Controllers\AccountAuditController;
use App\Http\Controllers\AccountInvitationController;
use App\Http\Controllers\ActivateAccountController;
use App\Http\Controllers\ActorJwksController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\ConfirmPasswordController;
use App\Http\Controllers\EndSessionController;
use App\Http\Controllers\GeneratedDraftPdfController;
use App\Http\Controllers\GeneratedPublicationPdfController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\MediaLibraryController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\PdfDownloadSettingsController;
use App\Http\Controllers\PrivateAccountController;
use App\Http\Controllers\PrivateMediaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicationController;
use App\Http\Controllers\PublicationShareController;
use App\Http\Controllers\ResumeDraftController;
use App\Http\Controllers\SecondFactorController;
use App\Http\Controllers\StorageReservationController;
use App\Http\Controllers\SubmittedMaterialController;
use App\Http\Controllers\UploadedDraftPdfController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\YoutubeLinkController;
use App\Http\Middleware\CurrentAccountSession;
use App\Http\Middleware\LoginThrottle;
use App\Http\Middleware\ProtectIdentityResponses;
use App\Http\Middleware\RecentAuthentication;
use App\Http\Middleware\RequireSecondFactor;
use App\Http\Middleware\ShareWorkspace;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::get('/', fn () => Inertia::render('Welcome', ['appName' => config('app.name')]))->name('home');

if (config('identity.enabled')) {
    Route::get('/.well-known/jwks.json', [ActorJwksController::class, 'show'])->middleware('throttle:120,1,actor-jwks');
    Route::get('/identity/authorize', [IdentityController::class, 'authorize'])
        ->middleware(['auth', CurrentAccountSession::class, RequireSecondFactor::class, 'throttle:20,1,core-authorize']);
}

Route::middleware(ProtectIdentityResponses::class)->group(function () {
    Route::get('/shared', [PublicationShareController::class, 'gate']);
    Route::post('/shared/access', [PublicationShareController::class, 'admit']);
    Route::get('/shared/view', [PublicationShareController::class, 'show']);
    Route::get('/shared/files/{artifactId}', [PublicationShareController::class, 'file']);
    Route::get('/shared/pdfs/{variant}/{artifactId}', [PublicationShareController::class, 'pdf']);
    Route::get('/shared/youtube/{linkId}/{kind}', [PublicationShareController::class, 'youtube']);
    Route::post('/shared/leave', [PublicationShareController::class, 'leave']);
    Route::get('/activate', [ActivateAccountController::class, 'create'])->name('activation.create');
    Route::post('/activate', [ActivateAccountController::class, 'store'])->middleware('throttle:10,1')->name('activation.store');
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware(LoginThrottle::class)->name('login.store');
        Route::get('/two-factor-challenge', [SecondFactorController::class, 'challenge'])->name('two-factor.login');
        Route::post('/two-factor-challenge', [SecondFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
    });
    Route::post('/logout', [EndSessionController::class, 'destroy'])->middleware('throttle:10,1')->name('logout');
    Route::get('/forgot-password', fn () => Inertia::render('AuthForm', ['mode' => 'forgot']))->name('password.request');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'request'])->middleware('throttle:recovery')->name('password.email');
    Route::get('/reset-password', fn () => Inertia::render('AuthForm', ['mode' => 'reset']))->name('password.reset');
    Route::post('/reset-password', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:recovery')->name('password.update');

    Route::middleware(['auth', CurrentAccountSession::class, RequireSecondFactor::class, ShareWorkspace::class])->group(function () {
        Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace');
        Route::get('/workspace/resumes', [ResumeDraftController::class, 'index'])->name('resumes.index');
        Route::get('/workspace/resumes/trash', [ResumeDraftController::class, 'trash']);
        Route::get('/workspace/media', [MediaLibraryController::class, 'index'])->name('media.index');
        Route::post('/media/text', [MediaLibraryController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/media/images', [MediaLibraryController::class, 'image'])->middleware('throttle:20,1');
        Route::post('/media/pdfs', [MediaLibraryController::class, 'pdf'])->middleware('throttle:20,1');
        Route::post('/media/av', [MediaLibraryController::class, 'av'])->middleware('throttle:20,1');
        Route::post('/media/youtube', [YoutubeLinkController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/media/youtube/{linkId}', [YoutubeLinkController::class, 'show']);
        Route::post('/media/youtube/{linkId}/retirement', [YoutubeLinkController::class, 'retire'])->middleware('throttle:20,1');
        Route::get('/resumes/{id}/drafts/{locale}/youtube/{linkId}', [YoutubeLinkController::class, 'draft']);
        Route::get('/media/{artifactId}', [PrivateMediaController::class, 'show']);
        Route::get('/media/{artifactId}/content', [PrivateMediaController::class, 'content']);
        Route::get('/media/{artifactId}/retirement', [MediaLibraryController::class, 'retirement'])->middleware('throttle:20,1');
        Route::post('/media/{artifactId}/retirement', [MediaLibraryController::class, 'retirement'])->middleware('throttle:20,1');
        Route::get('/resumes/{id}/drafts/{locale}/media/{artifactId}/content', [PrivateMediaController::class, 'draftContent']);
        Route::post('/resumes', [ResumeDraftController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/resumes/{id}/submission-contexts', [SubmittedMaterialController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/resumes/{id}/submissions', [SubmittedMaterialController::class, 'index']);
        Route::get('/resumes/{id}/submission-contexts/{applicationId}', [SubmittedMaterialController::class, 'show']);
        Route::get('/resumes/{id}/submission-contexts/{applicationId}/details', [SubmittedMaterialController::class, 'details']);
        Route::patch('/resumes/{id}/submission-contexts/{applicationId}/details', [SubmittedMaterialController::class, 'updateDetails'])->middleware('throttle:20,1');
        Route::post('/resumes/{id}/submission-contexts/{applicationId}/preparation', [SubmittedMaterialController::class, 'prepare'])->middleware('throttle:20,1');
        Route::post('/resumes/{id}/submission-contexts/{applicationId}/review', [SubmittedMaterialController::class, 'review'])->middleware('throttle:20,1');
        Route::post('/resumes/{id}/submission-contexts/{applicationId}/captures', [SubmittedMaterialController::class, 'capture'])->middleware('throttle:10,1');
        Route::post('/resumes/{id}/submission-contexts/{applicationId}/captures/{captureId}/reconcile', [SubmittedMaterialController::class, 'reconcile'])->middleware('throttle:10,1');
        Route::get('/resumes/{id}/submission-contexts/{applicationId}/events/{eventId}', [SubmittedMaterialController::class, 'event']);
        Route::get('/resumes/{id}/submission-contexts/{applicationId}/events/{eventId}/files/{artifactId}', [SubmittedMaterialController::class, 'file']);
        Route::post('/resumes/{id}/drafts', [ResumeDraftController::class, 'variant'])->middleware('throttle:20,1');
        Route::get('/resumes/{id}/drafts/{locale}', [ResumeDraftController::class, 'show']);
        Route::get('/resumes/{id}/drafts/{locale}/publication', [PublicationController::class, 'review']);
        Route::post('/resumes/{id}/drafts/{locale}/publications', [PublicationController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/resumes/{id}/publications/{publicationId}', [PublicationController::class, 'show']);
        Route::post('/resumes/{id}/publications/{publicationId}/withdrawal', [PublicationController::class, 'withdraw'])->middleware('throttle:10,1');
        Route::get('/resumes/{id}/publications/{publicationId}/sharing', [PublicationShareController::class, 'index']);
        Route::post('/resumes/{id}/publications/{publicationId}/shares', [PublicationShareController::class, 'store'])->middleware('throttle:6,1');
        Route::patch('/resumes/{id}/publications/{publicationId}/shares/{shareId}', [PublicationShareController::class, 'update'])->middleware('throttle:10,1');
        Route::post('/resumes/{id}/publications/{publicationId}/pdfs', [GeneratedPublicationPdfController::class, 'store'])->middleware('throttle:6,1');
        Route::post('/resumes/{id}/publications/{publicationId}/pdfs/{renditionId}/recovery', [GeneratedPublicationPdfController::class, 'recover'])->middleware('throttle:6,1');
        Route::get('/resumes/{id}/publications/{publicationId}/pdfs/{renditionId}/reconciliation', [GeneratedPublicationPdfController::class, 'reconciliation'])->middleware('throttle:10,1');
        Route::post('/resumes/{id}/publications/{publicationId}/pdfs/{renditionId}/reconciliation', [GeneratedPublicationPdfController::class, 'reconciliation'])->middleware('throttle:6,1');
        Route::get('/resumes/{id}/publications/{publicationId}/media/{artifactId}', [PrivateMediaController::class, 'publicationContent']);
        Route::post('/resumes/{id}/drafts/{locale}/pdfs', [GeneratedDraftPdfController::class, 'store'])->middleware('throttle:6,1');
        Route::put('/resumes/{id}/drafts/{locale}/uploaded-pdf', [UploadedDraftPdfController::class, 'update'])->middleware('throttle:20,1');
        Route::put('/resumes/{id}/drafts/{locale}/pdf-downloads', [PdfDownloadSettingsController::class, 'update'])->middleware('throttle:20,1');
        Route::get('/resumes/{id}/drafts/{locale}/pdf-downloads/{variant}/{artifactId}', [PrivateMediaController::class, 'pdfContent']);
        Route::patch('/resumes/{id}/drafts/{locale}', [ResumeDraftController::class, 'update']);
        Route::patch('/resumes/{id}/drafts/{locale}/trash', [ResumeDraftController::class, 'changeTrash'])->middleware('throttle:20,1');
        Route::get('/resumes/{id}/drafts/{locale}/source', [ResumeDraftController::class, 'preview']);
        Route::post('/resumes/{id}/drafts/{locale}/apply', [ResumeDraftController::class, 'apply']);
        Route::get('/workspace/applications', [ApplicationController::class, 'index']);
        Route::get('/workspace/applications/trash', [ApplicationController::class, 'trash']);
        Route::post('/applications', [ApplicationController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/applications/{applicationId}', [ApplicationController::class, 'show']);
        Route::get('/applications/{applicationId}/details', [ApplicationController::class, 'details']);
        Route::patch('/applications/{applicationId}/details', [SubmittedMaterialController::class, 'updateCanonicalDetails'])->middleware('throttle:20,1');
        Route::patch('/applications/{applicationId}/archive', [ApplicationController::class, 'archive'])->middleware('throttle:20,1');
        Route::patch('/applications/{applicationId}/trash', [ApplicationController::class, 'changeTrash'])->middleware('throttle:20,1');
        Route::get('/applications/{applicationId}/progress', [ApplicationController::class, 'progress']);
        Route::post('/applications/{applicationId}/progress', [ApplicationController::class, 'recordProgress'])->middleware('throttle:20,1');
        Route::get('/applications/{applicationId}/resume', [ApplicationController::class, 'resume']);
        Route::patch('/applications/{applicationId}/resume', [ApplicationController::class, 'changeResume'])->middleware('throttle:20,1');
        Route::get('/workspace/{section}', [WorkspaceController::class, 'section'])->whereIn('section', ['projectforge'])->name('workspace.section');
        Route::get('/account', [PrivateAccountController::class, 'show'])->name('account.show');
        Route::get('/account/storage-reservations', [StorageReservationController::class, 'index']);
        Route::post('/account/storage-reservations', [StorageReservationController::class, 'store'])->middleware('throttle:20,1');
        Route::put('/account/storage-reservations/{id}/content', [StorageReservationController::class, 'content'])->middleware('throttle:20,1');
        Route::delete('/account/storage-reservations/{id}', [StorageReservationController::class, 'destroy'])->middleware('throttle:20,1');
        Route::get('/account/storage-reservations/{id}/reconciliation', [StorageReservationController::class, 'reconciliation']);
        Route::post('/account/storage-reservations/{id}/reconciliation', [StorageReservationController::class, 'reconciliation'])->middleware('throttle:6,1');
        Route::get('/accounts/{userId}', [PrivateAccountController::class, 'show'])->name('account.private');
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::get('/profiles/{profileId}', [ProfileController::class, 'show'])->name('profile.private');
        Route::patch('/profiles/{profileId}', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('/user/confirm-password', fn () => Inertia::render('AuthForm', ['mode' => 'confirm']))->name('password.confirm');
        Route::post('/user/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.confirm.store');
        Route::middleware(RecentAuthentication::class)->group(function () {
            Route::delete('/account/sessions', [PrivateAccountController::class, 'revoke'])->name('sessions.revoke-all');
            Route::post('/account/sessions/{digest}/revoke', [PrivateAccountController::class, 'revoke'])->name('sessions.revoke');
            Route::get('/security/two-factor', [SecondFactorController::class, 'setup'])->name('two-factor.setup');
            Route::post('/user/two-factor-authentication', [SecondFactorController::class, 'enable'])->middleware('throttle:6,1')->name('two-factor.enable');
            Route::post('/user/confirmed-two-factor-authentication', [SecondFactorController::class, 'confirm'])->middleware('throttle:two-factor')->name('two-factor.confirm');
            Route::post('/user/two-factor-recovery-codes', [SecondFactorController::class, 'regenerate'])->middleware('throttle:6,1')->name('two-factor.recovery-codes');
            Route::delete('/user/two-factor-authentication', [SecondFactorController::class, 'disable'])->name('two-factor.disable');
        });
    });
    Route::middleware(['can:invite,'.User::class, CurrentAccountSession::class, RequireSecondFactor::class, RecentAuthentication::class, ShareWorkspace::class])->group(function () {
        Route::get('/admin/invitations', [AccountInvitationController::class, 'create'])->name('invitations.create');
        Route::post('/admin/invitations', [AccountInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');
    });
    Route::middleware(['can:viewAccountAudit,'.User::class, CurrentAccountSession::class, RequireSecondFactor::class, RecentAuthentication::class, ShareWorkspace::class])->group(function () {
        Route::get('/admin/account-audit', [AccountAuditController::class, 'index'])->name('accounts.audit');
    });
    Route::middleware(['can:manageAccounts,'.User::class, CurrentAccountSession::class, RequireSecondFactor::class, RecentAuthentication::class, ShareWorkspace::class])->group(function () {
        Route::get('/admin/accounts', [AccountAdministrationController::class, 'index'])->name('accounts.manage');
        Route::post('/admin/accounts/{userId}/{operation}', [AccountAdministrationController::class, 'change'])->whereIn('operation', ['state', 'administrator', 'revoke_sessions'])->middleware('throttle:20,1,account-administration')->name('accounts.change');
    });
});
