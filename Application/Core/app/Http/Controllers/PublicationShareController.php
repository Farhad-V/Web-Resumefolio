<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\PublicationShares;
use App\Support\AccountPassword;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PublicationShareController extends Controller
{
    public function index(Request $request, PublicationShares $shares, string $id, string $publicationId)
    {
        $sharing = $shares->listing($request->user(), SessionContext::fromRequest($request), $id, $publicationId);

        return $request->expectsJson() ? response()->json(['sharing' => $sharing]) : Inertia::render('PublicationSharing', ['sharing' => $sharing]);
    }

    public function store(Request $request, PublicationShares $shares, string $id, string $publicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'password', 'password_confirmation', 'includeFiles', 'includeYoutube']) === [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'], 'password' => AccountPassword::rules(), 'includeFiles' => ['sometimes', 'boolean'], 'includeYoutube' => ['sometimes', 'boolean']]);

        return $this->ownerResult($request, $id, $publicationId, fn () => $shares->create($request->user(), SessionContext::fromRequest($request), $id, $publicationId, $data));
    }

    public function update(Request $request, PublicationShares $shares, string $id, string $publicationId, string $shareId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['action', 'expectedGeneration', 'password', 'password_confirmation']) === [], 422);
        $data = $request->validate(['action' => ['required', 'in:disable,password'], 'expectedGeneration' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'password' => $request->input('action') === 'password' ? AccountPassword::rules() : ['prohibited']]);

        return $this->ownerResult($request, $id, $publicationId, fn () => ['created' => false, 'share' => $shares->change($request->user(), SessionContext::fromRequest($request), $id, $publicationId, $shareId, $data)]);
    }

    private function ownerResult(Request $request, string $id, string $publicationId, \Closure $command)
    {
        $return = '/resumes/'.$id.'/publications/'.$publicationId.'/sharing';
        try {
            $result = $command();
        } catch (HttpException $exception) {
            if ($request->expectsJson() || $exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect($return)->withErrors(['share' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['share' => $result['share']], $result['created'] ? 201 : 200)
            : redirect($return)->with('status', 'Share saved. Previous viewer sessions are denied after a password change or disable.');
    }

    public function gate()
    {
        return Inertia::render('SharedPublication', ['content' => null]);
    }

    public function admit(Request $request, PublicationShares $shares)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['shareToken', 'password']) === [], 422);
        $data = $request->validate(['shareToken' => ['required', 'regex:/\A[a-f0-9]{64}\z/'], 'password' => ['required', 'string', 'max:128']]);
        $ip = hash('sha256', (string) $request->ip());
        $keys = ['share.link.'.hash('sha256', $data['shareToken'].$ip), 'share.ip.'.$ip];
        if (RateLimiter::tooManyAttempts($keys[0], 5) || RateLimiter::tooManyAttempts($keys[1], 30)) {
            return response('Too many attempts. Try again later.', 429)->header('Retry-After', (string) max(RateLimiter::availableIn($keys[0]), RateLimiter::availableIn($keys[1])));
        }
        $request->session()->forget('viewer');
        try {
            $proof = $shares->admit($data['shareToken'], $data['password']);
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }
            $proof = null;
        }
        if ($proof === null) {
            foreach ($keys as $key) {
                RateLimiter::hit($key, 900);
            }
            throw ValidationException::withMessages(['password' => 'The link or password is unavailable or incorrect.']);
        }
        // Viewer proof never creates or upgrades a private account login.
        $request->session()->regenerate();
        $request->session()->put('viewer', $proof);

        return $request->expectsJson() ? response()->json(['admitted' => true]) : redirect('/shared/view');
    }

    public function show(Request $request, PublicationShares $shares)
    {
        try {
            $content = $shares->view($request->session()->get('viewer', []));
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }
            $request->session()->forget('viewer');
            if ($request->expectsJson()) {
                abort(403);
            }

            return redirect('/shared')->withErrors(['password' => 'Access expired or changed. Open the original link and enter its current password.']);
        }
        $request->session()->put('viewer.lastSeenAt', now()->timestamp);

        return $request->expectsJson() ? response()->json(['content' => $content]) : Inertia::render('SharedPublication', ['content' => $content]);
    }

    public function leave(Request $request)
    {
        $request->session()->forget('viewer');

        return redirect('/shared');
    }

    public function youtube(Request $request, PublicationShares $shares, string $linkId, string $kind)
    {
        try {
            abort_unless(in_array($kind, ['player', 'watch'], true) && preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $linkId), 404);
            $link = $shares->youtube($request->session()->get('viewer', []), $linkId);
        } catch (ModelNotFoundException $exception) {
            return response('Shared video unavailable.', 404);
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }
            if ($exception->getStatusCode() === 403) {
                $request->session()->forget('viewer');
            }

            return response('Shared video unavailable. Reopen the link if access changed.', $exception->getStatusCode());
        }
        $request->session()->put('viewer.lastSeenAt', now()->timestamp);
        if ($kind === 'watch') {
            return redirect()->away($link['url']);
        }

        return response()->view('shared-youtube-player', ['link' => $link])->header('Content-Security-Policy', "default-src 'none'; frame-src https://www.youtube-nocookie.com; style-src 'unsafe-inline'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
    }

    public function pdf(Request $request, PublicationShares $shares, string $variant, string $artifactId)
    {
        return $this->file($request, $shares, $artifactId, $variant);
    }

    public function file(Request $request, PublicationShares $shares, string $artifactId, string $variant = 'media')
    {
        try {
            abort_unless(preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $artifactId), 404);
            $result = $shares->file($request->session()->get('viewer', []), $artifactId, $variant);
        } catch (ModelNotFoundException $exception) {
            return response('Shared file unavailable.', 404);
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [403, 404, 409], true)) {
                throw $exception;
            }
            if ($exception->getStatusCode() === 403) {
                $request->session()->forget('viewer');
            }

            return response('Shared file unavailable. Reopen the link if access changed.', $exception->getStatusCode());
        }
        $request->session()->put('viewer.lastSeenAt', now()->timestamp);

        return app(PrivateMediaController::class)->resolved($request, $result);
    }
}
