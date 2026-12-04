<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\PublishesResumes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PublicationController extends Controller
{
    public function withdraw(Request $request, PublishesResumes $publications, string $id, string $publicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'expectedLiveVersion', 'confirmed']) === [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid'], 'expectedLiveVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'confirmed' => ['required', 'accepted']]);
        try {
            $publication = $publications->withdraw($request->user(), SessionContext::fromRequest($request), $id, $publicationId, $data);
        } catch (HttpException $error) {
            if ($request->expectsJson() || ! in_array($error->getStatusCode(), [409, 422], true)) {
                throw $error;
            }

            return redirect('/resumes/'.$id.'/publications/'.$publicationId)->withErrors(['withdrawal' => $error->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['publication' => $publication]) : redirect('/resumes/'.$id.'/publications/'.$publicationId)->with('status', 'Publication withdrawn. Private material and actual-submission history are retained.');
    }

    public function review(Request $request, PublishesResumes $publications, string $id, string $locale)
    {
        $candidate = $publications->review($request->user(), SessionContext::fromRequest($request), $id, $locale);

        return $request->expectsJson() ? response()->json(['candidate' => $candidate]) : Inertia::render('PublicationReview', ['candidate' => $candidate]);
    }

    public function store(Request $request, PublishesResumes $publications, string $id, string $locale)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'reviewToken', 'confirmed', 'displayName', 'contactMethod']) === [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'], 'reviewToken' => ['required', 'regex:/\A[0-9a-f]{64}\z/'],
            'confirmed' => ['required', 'accepted'], 'displayName' => ['required', 'string', 'max:120', 'regex:/\S/u'], 'contactMethod' => ['required', 'string', 'max:254', 'regex:/\S/u']]);
        try {
            $result = $publications->publish($request->user(), SessionContext::fromRequest($request), $id, $locale, $data);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || ! in_array($exception->getStatusCode(), [409, 422], true)) {
                throw $exception;
            }

            return redirect('/resumes/'.$id.'/drafts/'.$locale.'/publication')->withErrors(['publication' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['publication' => $result['publication']], $result['created'] ? 201 : 200)
            : redirect('/resumes/'.$id.'/publications/'.$result['publication']['id'])->with('status', 'Your exact selected version was published. Employer sharing is not enabled.');
    }

    public function show(Request $request, PublishesResumes $publications, string $id, string $publicationId)
    {
        $publication = $publications->historical($request->user(), SessionContext::fromRequest($request), $id, $publicationId);

        return $request->expectsJson() ? response()->json(['publication' => $publication]) : Inertia::render('PublicationShow', ['publication' => $publication]);
    }
}
