<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\StorageReservations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ApplicationController extends Controller
{
    public function index(Request $request, StorageReservations $storage)
    {
        $applications = $storage->applicationOverview($request->user(), SessionContext::fromRequest($request));

        return $request->expectsJson() ? response()->json(['applications' => $applications]) : Inertia::render('ApplicationIndex', ['applications' => $applications]);
    }

    public function show(Request $request, StorageReservations $storage, string $applicationId)
    {
        $app = $storage->applicationAssociation($request->user(), SessionContext::fromRequest($request), $applicationId);

        return redirect($app['resumeId'] === null ? '/applications/'.$applicationId.'/resume' : '/resumes/'.$app['resumeId'].'/submission-contexts/'.$applicationId.'/details');
    }

    public function resume(Request $request, StorageReservations $storage, string $applicationId)
    {
        $app = $storage->applicationAssociation($request->user(), SessionContext::fromRequest($request), $applicationId);

        return $request->expectsJson() ? response()->json(['application' => $app]) : Inertia::render('ApplicationResume', ['application' => $app]);
    }

    public function changeResume(Request $request, StorageReservations $storage, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['expectedVersion', 'resumeId']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'resumeId' => ['required', 'uuid']]);
        try {
            $storage->changeApplicationResume($request->user(), SessionContext::fromRequest($request), $applicationId, $data['expectedVersion'], $data['resumeId']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['resumeId' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['resumeId' => $data['resumeId']]) : redirect('/resumes/'.$data['resumeId'].'/submission-contexts/'.$applicationId.'/details')->with('status', 'Associated resume saved. Previous material records are unchanged.');
    }
}
