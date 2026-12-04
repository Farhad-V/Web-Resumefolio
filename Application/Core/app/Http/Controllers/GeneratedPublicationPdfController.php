<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\GeneratedPublicationPdfs;
use App\Services\StorageReservations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GeneratedPublicationPdfController extends Controller
{
    public function reconciliation(Request $request, StorageReservations $reservations, string $id, string $publicationId, string $renditionId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), $request->isMethod('post') ? ['operationId', 'reviewToken', 'confirmed'] : []) === [], 422);
        $data = $request->isMethod('post') ? $request->validate(['operationId' => ['required', 'uuid'], 'reviewToken' => ['required', 'regex:/\A[0-9a-f]{64}\z/'], 'confirmed' => ['required', 'accepted']]) : null;
        $publicationPath = '/resumes/'.$id.'/publications/'.$publicationId;
        $path = $publicationPath.'/pdfs/'.$renditionId.'/reconciliation';
        try {
            $result = $reservations->reconcilePublicationPdf($request->user(), SessionContext::fromRequest($request), $id, $publicationId, $renditionId, $data);
        } catch (HttpException $error) {
            if ($request->expectsJson() || ! in_array($error->getStatusCode(), [409, 429, 503], true)) {
                throw $error;
            }

            return redirect($publicationPath)->withErrors(['pdf' => $error->getMessage() ?: 'This attempt could not be verified. Reload its saved state.']);
        }
        if ($request->expectsJson()) {
            return response()->json($result);
        }
        if ($request->isMethod('post')) {
            return redirect($path)->with('status', $result['outcome'] === 'released' ? 'Interrupted attempt cancelled and its temporary storage released.'
                : ($result['outcome'] === 'orphan_preserved' ? 'Interrupted attempt cancelled. Its private file is retained for separate review.' : 'Cleanup is not yet confirmed. Review the saved state.'));
        }

        return Inertia::render('PublicationPdfReconciliation', ['reconciliation' => $result, 'path' => $path, 'publicationPath' => $publicationPath, 'csrfToken' => Inertia::always(fn () => csrf_token())]);
    }

    public function recover(Request $request, StorageReservations $reservations, string $id, string $publicationId, string $renditionId)
    {
        abort_unless($request->except('_token') === [], 422);
        $return = '/resumes/'.$id.'/publications/'.$publicationId;
        try {
            $result = $reservations->recoverPublicationPdf($request->user(), SessionContext::fromRequest($request), $id, $publicationId, $renditionId);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }

            return redirect($return)->withErrors(['pdf' => $exception->getMessage() ?: 'Recovery was not confirmed. Reload the saved result.']);
        }

        return $request->expectsJson() ? response()->json($result) : redirect($return)->with('status', $result['outcome'] === 'abandoned_preserved'
            ? 'Interrupted attempt marked failed. Existing files and storage charges were preserved. You may deliberately try generation again.' : 'The attempt already has a saved outcome. Its result was preserved.');
    }

    public function store(Request $request, GeneratedPublicationPdfs $pdfs, string $id, string $publicationId)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['operationId']) !== [], 422);
        $data = $request->validate(['operationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/']]);
        $return = '/resumes/'.$id.'/publications/'.$publicationId;
        try {
            $result = $pdfs->generate($request->user(), SessionContext::fromRequest($request), $id, $publicationId, $data['operationId']);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }

            return redirect($return)->withErrors(['pdf' => $exception->getMessage() ?: 'PDF generation was not confirmed. Reload the saved result.']);
        }
        if ($request->expectsJson()) {
            return response()->json(['rendition' => $result['rendition']], $result['created'] ? 201 : 200);
        }

        return redirect($return)->with('status', $result['rendition']['state'] === 'available' ? 'Your publication PDF is ready.' : 'Check the saved PDF generation state.');
    }
}
