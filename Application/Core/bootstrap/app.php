<?php

use App\Http\Middleware\BoundIncomingContent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ValidateReceivingPostSize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(BoundIncomingContent::class);
        $middleware->replace(ValidatePostSize::class, ValidateReceivingPostSize::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->trimStrings(except: ['actualCoverLetter', 'coverLetter']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Auth pages intentionally suppress Referrer. Inertia visits or another
        // session read may leave the previous full-page URL on a different form.
        $exceptions->render(function (ValidationException $exception, Request $request) {
            $target = match ($request->route()?->getName()) {
                'login.store' => '/login',
                'password.email' => '/forgot-password',
                'password.update' => '/reset-password',
                'two-factor.verify' => '/two-factor-challenge',
                'password.confirm.store' => '/user/confirm-password',
                'activation.store' => '/activate',
                'invitations.store' => '/admin/invitations',
                default => null,
            };
            if ($request->isMethod('POST') && $target !== null) {
                $exception->redirectTo($target);
            }

            // Fall through to Laravel's ordinary renderer, including JSON 422,
            // the original errors/error bag and configured secret redaction.
            return null;
        });
        $exceptions->dontFlash(['token', 'shareToken', 'captureReview', 'actualCoverLetter', 'password', 'password_confirmation', 'code', 'recovery_code', 'state', 'code_verifier', 'client_secret', 'access_token']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => $request->is('api/identity/*') || $request->expectsJson());
    })->create();
