<?php

use App\Http\Middleware\BoundIncomingContent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ValidateReceivingPostSize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(BoundIncomingContent::class);
        $middleware->replace(ValidatePostSize::class, ValidateReceivingPostSize::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->trimStrings(except: ['actualCoverLetter', 'coverLetter']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'shareToken', 'captureReview', 'actualCoverLetter', 'password', 'password_confirmation', 'code', 'recovery_code', 'state', 'code_verifier', 'client_secret', 'access_token']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => $request->is('api/identity/*') || $request->expectsJson());
    })->create();
