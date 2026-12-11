<?php

use App\Api\ApiProblem;
use App\Http\Middleware\GuardNativeGit;
use App\Http\Middleware\HandleInertiaRequests;
use App\Identity\IdentityFailure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: [fn (Request $request) => $request->is('api/v1/*', 'workspace/repositories', 'workspace/repositories/*')]);
        $middleware->convertEmptyStringsToNull(except: [fn (Request $request) => $request->is('api/v1/*', 'workspace/repositories', 'workspace/repositories/*')]);
        $middleware->prepend(GuardNativeGit::class);
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $e) {
            // Versioned API rendering emits bounded diagnostic metadata below.
            // Do not also log raw database queries or exception payloads.
            return request()->is('api/v1/*', 'workspace/repositories', 'workspace/repositories/*') ? false : null;
        });
        $exceptions->dontFlash(['code', 'state', 'code_verifier', 'token', 'access_token', 'payload', 'signature', 'nonce']);
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/v1/*', 'workspace/repositories', 'workspace/repositories/*')) {
                return ApiProblem::response($e);
            }
            if ($request->is('identity/*', 'api/identity', 'api/git/authorize', 'api/git/storage', 'api/git/broker/*')) {
                return IdentityFailure::response($e);
            }
        });
    })->create();
