<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\GeneratedDraftPdfs;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GeneratedDraftPdfController extends Controller
{
    public function store(Request $request, GeneratedDraftPdfs $pdfs, string $id, string $locale)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['expectedVersion', 'operationId']) !== [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'operationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/']]);
        $return = '/resumes/'.$id.'/drafts/'.$locale;
        try {
            $result = $pdfs->generate($request->user(), SessionContext::fromRequest($request), $id, $locale, (int) $data['expectedVersion'], $data['operationId']);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }

            return redirect($return)->withErrors(['pdf' => $exception->getMessage() ?: 'PDF generation was not confirmed. Reload the saved results.']);
        }
        if ($request->expectsJson()) {
            return response()->json(['rendition' => $result['rendition']], $result['created'] ? 201 : 200);
        }

        return redirect($return)->with('status', $result['rendition']['state'] === 'available' ? 'Your private draft PDF is ready.' : 'Check the saved PDF generation state.');
    }
}
