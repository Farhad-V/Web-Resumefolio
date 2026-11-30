<?php

use App\Http\Middleware\BoundIncomingContent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ValidateReceivingPostSize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\ValidatePostSize;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(BoundIncomingContent::class);
        $middleware->replace(ValidatePostSize::class, ValidateReceivingPostSize::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'password', 'password_confirmation', 'code', 'recovery_code']);
    })->create();
