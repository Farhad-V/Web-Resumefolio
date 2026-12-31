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
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:all,preparing,ready,submitted,interview,offer,rejected,withdrawn'],
            'scope' => ['nullable', 'in:all,active,archived'],
            'view' => ['nullable', 'in:all,followups,reminders'],
            'dueBy' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
        ]);
        $filters = ['q' => trim($input['q'] ?? ''), 'status' => $input['status'] ?? 'all',
            'scope' => $input['scope'] ?? 'all', 'view' => $input['view'] ?? 'all', 'dueBy' => $input['dueBy'] ?? ''];
        if ($filters['view'] === 'reminders') {
            $filters['scope'] = 'active';
        }
        $applications = $storage->applicationOverview($request->user(), SessionContext::fromRequest($request), $filters);

        return $request->expectsJson() ? response()->json(['applications' => $applications]) : Inertia::render('ApplicationIndex', ['applications' => $applications]);
    }

    public function show(Request $request, StorageReservations $storage, string $applicationId)
    {
        $app = $storage->applicationAssociation($request->user(), SessionContext::fromRequest($request), $applicationId);

        return redirect($app['resumeId'] === null ? '/applications/'.$applicationId.'/details' : '/resumes/'.$app['resumeId'].'/submission-contexts/'.$applicationId.'/details');
    }

    public function store(Request $request, StorageReservations $storage)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'company', 'opportunityTitle', 'resumeId']) === [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid'], 'company' => ['required', 'string', 'max:255', 'regex:/\S/u'], 'opportunityTitle' => ['required', 'string', 'max:255', 'regex:/\S/u'], 'resumeId' => ['nullable', 'uuid']]);
        $app = $storage->createSubmissionContext($request->user(), SessionContext::fromRequest($request), $data['resumeId'] ?? null, $data);

        return $request->expectsJson() ? response()->json(['application' => $app], 201) : redirect('/applications/'.$app['id'].'/details')->with('status', 'Application created.');
    }

    public function details(Request $request, StorageReservations $storage, string $applicationId)
    {
        $app = $storage->privateApplicationDetails($request->user(), SessionContext::fromRequest($request), $applicationId);

        return $request->expectsJson() ? response()->json(['application' => $app]) : Inertia::render('ApplicationDetails', ['application' => $app]);
    }

    public function archive(Request $request, StorageReservations $storage, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['expectedVersion', 'archived']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'archived' => ['required', 'boolean']]);
        try {
            $result = $storage->setApplicationArchived($request->user(), SessionContext::fromRequest($request), $applicationId, (int) $data['expectedVersion'], (bool) $data['archived']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['archive' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['application' => $result]) : redirect('/applications/'.$applicationId.'/details')->with('status', $result['archived'] ? 'Application archived. Recorded history is preserved.' : 'Application restored.');
    }

    public function trash(Request $request, StorageReservations $storage)
    {
        $items = $storage->applicationTrash($request->user(), SessionContext::fromRequest($request));

        return $request->expectsJson() ? response()->json(['trash' => $items]) : Inertia::render('ApplicationTrash', ['trash' => $items]);
    }

    public function changeTrash(Request $request, StorageReservations $storage, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['expectedVersion', 'trashed', 'confirmed']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'trashed' => ['required', 'boolean'], 'confirmed' => ['required', 'accepted']]);
        try {
            $result = $storage->setApplicationTrashed($request->user(), SessionContext::fromRequest($request), $applicationId, (int) $data['expectedVersion'], (bool) $data['trashed']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['trash' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['application' => $result]) : redirect('/workspace/applications/trash')->with('status', $result['trashed'] ? 'Application moved to trash. Recover it within 30 days.' : 'Application recovered. Its previous archive state is unchanged.');
    }

    public function completeReminder(Request $request, StorageReservations $storage, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['expectedVersion', 'confirmed']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'confirmed' => ['required', 'accepted']]);
        try {
            $result = $storage->completeApplicationReminder($request->user(), SessionContext::fromRequest($request), $applicationId, $data['expectedVersion']);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['reminder' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['application' => $result]) : redirect('/applications/'.$applicationId.'/details')->with('status', 'Follow-up completed. Application status and recorded history are unchanged.');
    }

    public function progress(Request $request, StorageReservations $storage, string $applicationId)
    {
        $app = $storage->applicationProgress($request->user(), SessionContext::fromRequest($request), $applicationId);

        return $request->expectsJson() ? response()->json(['application' => $app]) : Inertia::render('ApplicationProgress', ['application' => $app]);
    }

    public function recordProgress(Request $request, StorageReservations $storage, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'expectedVersion', 'status', 'offerOutcome', 'reason', 'effectiveAt', 'confirmed']) === [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid'], 'expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'status' => ['required', 'in:preparing,ready,submitted,interview,offer,rejected,withdrawn'], 'offerOutcome' => ['nullable', 'prohibited_unless:status,offer', 'in:accepted,declined'],
            'reason' => ['nullable', 'string', 'max:2048'], 'confirmed' => ['required', 'accepted'],
            'effectiveAt' => ['nullable', 'string', 'max:64', 'date', 'regex:/T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/', 'after_or_equal:1970-01-01T00:00:01Z', 'before_or_equal:2038-01-19T03:14:07Z']]);
        try {
            $result = $storage->recordApplicationProgress($request->user(), SessionContext::fromRequest($request), $applicationId, $data);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['progress' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['event' => $result['event']], $result['created'] ? 201 : 200) : redirect('/applications/'.$applicationId.'/progress')->with('status', 'Progress recorded. Actual material records are unchanged.');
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
