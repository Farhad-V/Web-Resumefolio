<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\PrivateMedia;
use App\Services\StorageReservations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SubmittedMaterialController extends Controller
{
    public function index(Request $request, StorageReservations $storage, string $id)
    {
        return Inertia::render('SubmissionContexts', ['contexts' => $storage->submissionContexts($request->user(), SessionContext::fromRequest($request), $id)]);
    }

    public function show(Request $request, StorageReservations $storage, string $id, string $applicationId)
    {
        $application = $storage->submissionWorkspace($request->user(), SessionContext::fromRequest($request), $id, $applicationId);

        return $request->expectsJson() ? response()->json(['application' => $application]) : Inertia::render('SubmittedMaterials', ['application' => $application, 'csrfToken' => Inertia::always(fn () => csrf_token())]);
    }

    public function prepare(Request $request, StorageReservations $storage, string $id, string $applicationId)
    {
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'locale' => ['nullable', 'in:en,de'],
            'resumeMode' => ['nullable', 'in:generated,uploaded'], 'resumeArtifactId' => ['nullable', 'uuid'], 'coverLetterKind' => ['nullable', 'in:text,file,none'],
            'actualCoverLetter' => ['nullable', 'string', 'max:100000'], 'coverLetterArtifactId' => ['nullable', 'uuid'], 'supportingArtifactIds' => ['array', 'max:20'], 'supportingArtifactIds.*' => ['uuid', 'distinct'],
            'submittedAt' => ['nullable', 'string', 'max:64'], 'submittedTimezone' => ['nullable', 'string', 'max:64'], 'channel' => ['nullable', 'in:manual,email,portal,other'],
            'contextNote' => ['nullable', 'string', 'max:2048'], 'correctsEventId' => ['nullable', 'uuid'], 'correctionReason' => ['nullable', 'string', 'max:2048']]);
        $storage->prepareSubmission($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $data);

        return response()->json(['saved' => true]);
    }

    public function details(Request $request, StorageReservations $storage, string $id, string $applicationId)
    {
        $application = $storage->submissionWorkspace($request->user(), SessionContext::fromRequest($request), $id, $applicationId);
        $application = array_intersect_key($application, array_flip(['id', 'resumeId', 'company', 'opportunityTitle', 'version', 'status', 'canCapture', 'canTrash', 'opportunityUrl', 'coverLetter', 'nextAction', 'followUpDate', 'followUpTimezone', 'reminderState']));

        return $request->expectsJson() ? response()->json(['application' => $application]) : Inertia::render('ApplicationDetails', ['application' => $application]);
    }

    public function updateCanonicalDetails(Request $request, StorageReservations $storage, string $applicationId)
    {
        return $this->updateDetails($request, $storage, null, $applicationId);
    }

    public function updateDetails(Request $request, StorageReservations $storage, ?string $id, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['expectedVersion', 'company', 'opportunityTitle', 'opportunityUrl', 'coverLetter', 'nextAction', 'followUpDate', 'followUpTimezone']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'company' => ['required', 'string', 'max:255', 'regex:/\S/u'], 'opportunityTitle' => ['required', 'string', 'max:255', 'regex:/\S/u'],
            'opportunityUrl' => ['present', 'nullable', 'url:http,https', 'max:2048'], 'coverLetter' => ['present', 'nullable', 'string', 'max:100000'],
            'nextAction' => ['present', 'nullable', 'string', 'max:2048'], 'followUpDate' => ['present', 'nullable', 'required_with:followUpTimezone', 'date_format:Y-m-d'],
            'followUpTimezone' => ['present', 'nullable', 'required_with:followUpDate', 'timezone', 'max:64']]);
        try {
            $storage->updateApplicationDetails($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $data);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['details' => 'This application changed or is archived. Reload saved details before editing.']);
        }

        return $request->expectsJson() ? response()->json(['saved' => true]) : redirect($id === null ? '/applications/'.$applicationId.'/details' : '/resumes/'.$id.'/submission-contexts/'.$applicationId.'/details')->with('status', 'Application details saved.');
    }

    public function store(Request $request, StorageReservations $storage, string $id)
    {
        $data = $request->validate(['operationId' => ['required', 'uuid'], 'company' => ['required', 'string', 'max:255', 'regex:/\S/u'], 'opportunityTitle' => ['required', 'string', 'max:255', 'regex:/\S/u']]);

        $application = $storage->createSubmissionContext($request->user(), SessionContext::fromRequest($request), $id, $data);

        return $request->expectsJson() ? response()->json(['application' => $application], 201) : redirect('/resumes/'.$id.'/submission-contexts/'.$application['id']);
    }

    public function review(Request $request, StorageReservations $storage, string $id, string $applicationId)
    {
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'locale' => ['required', 'in:en,de'],
            'resumeMode' => ['required', 'in:generated,uploaded'], 'resumeArtifactId' => ['required', 'uuid'], 'coverLetterKind' => ['required', 'in:text,file,none'],
            'actualCoverLetter' => ['required_if:coverLetterKind,text', 'prohibited_unless:coverLetterKind,text', 'string', 'max:100000', 'regex:/\S/u'],
            'coverLetterArtifactId' => ['required_if:coverLetterKind,file', 'prohibited_unless:coverLetterKind,file', 'uuid'],
            'supportingArtifactIds' => ['present', 'array', 'max:20'], 'supportingArtifactIds.*' => ['required', 'uuid', 'distinct'],
            'submittedAt' => ['required', 'date', 'regex:/T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/'],
            'submittedTimezone' => ['required', 'timezone', 'max:64'], 'channel' => ['required', 'in:manual,email,portal,other'], 'contextNote' => ['nullable', 'string', 'max:2048'],
            'correctsEventId' => ['nullable', 'uuid'], 'correctionReason' => ['required_with:correctsEventId', 'nullable', 'string', 'max:2048', 'regex:/\S/u']]);

        return response()->json(['review' => $storage->reviewSubmission($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $data)]);
    }

    public function capture(Request $request, StorageReservations $storage, string $id, string $applicationId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'captureReview', 'confirmedActual']) === [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid'], 'captureReview' => ['required', 'string', 'max:2000000'], 'confirmedActual' => ['required', 'accepted']]);
        $result = $storage->captureSubmission($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $data);

        return response()->json(['capture' => $result['capture']], $result['created'] ? 201 : 200);
    }

    public function reconcile(Request $request, StorageReservations $storage, string $id, string $applicationId, string $captureId)
    {
        return response()->json(['capture' => $storage->reconcileSubmission($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $captureId)]);
    }

    public function event(Request $request, StorageReservations $storage, string $id, string $applicationId, string $eventId)
    {
        $event = $storage->submissionEvent($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $eventId);

        return $request->expectsJson() ? response()->json(['event' => $event]) : Inertia::render('SubmissionEvent', ['event' => $event, 'path' => '/resumes/'.$id.'/submission-contexts/'.$applicationId]);
    }

    public function file(Request $request, StorageReservations $storage, string $id, string $applicationId, string $eventId, string $artifactId)
    {
        $event = $storage->submissionEvent($request->user(), SessionContext::fromRequest($request), $id, $applicationId, $eventId);
        $manifest = collect($event['material']['files'])->firstWhere('id', $artifactId);
        abort_unless($manifest !== null, 404);
        $result = app(PrivateMedia::class)->resolve($request->user(), SessionContext::fromRequest($request), $artifactId, true);
        abort_unless(bin2hex($result['artifact']->sha256) === $manifest['sha256'] && (int) $result['artifact']->size_bytes === $manifest['bytes'], 409);
        $result['artifact']->name = $manifest['name'];

        return app(PrivateMediaController::class)->resolved($request, $result);
    }
}
