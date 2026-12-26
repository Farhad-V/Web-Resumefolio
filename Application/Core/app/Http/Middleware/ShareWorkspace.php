<?php

namespace App\Http\Middleware;

use App\Auth\SessionContext;
use App\Identity\LocalIdentity;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ShareWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && SessionContext::fromRequest($request)->admitted($user)) {
            $url = config('workspace.forge_url');
            $parts = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
            $coreHosts = [strtolower(rtrim($request->getHost(), '.')), strtolower(rtrim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '.'))];
            $safe = is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ! empty($parts['host'])
                && ! isset($parts['user']) && ! isset($parts['pass'])
                && ! isset($parts['query']) && ! isset($parts['fragment']) && in_array($parts['path'] ?? '', ['', '/'], true)
                && ! in_array(strtolower(rtrim($parts['host'], '.')), $coreHosts, true);
            $local = LocalIdentity::enabled() && $url === LocalIdentity::FORGE
                && $request->getSchemeAndHttpHost() === LocalIdentity::CORE;
            $available = $user->projectforge_entitlement && ($safe || $local);
            Inertia::share('workspace', Inertia::always([
                'accountLabel' => $user->email_normalized, 'canAdmin' => $user->is_admin,
                'forge' => ['state' => ! $user->projectforge_entitlement ? 'not_entitled' : ($available ? 'available' : 'unavailable'),
                    'url' => $available ? rtrim($url, '/') : null],
            ]));
        }

        return $next($request);
    }
}
