<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\UploadedDraftPdfs;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UploadedDraftPdfController extends Controller
{
    public function update(Request $request, UploadedDraftPdfs $pdfs, string $id, string $locale)
    {
        abort_unless(array_diff(array_keys($request->except('_token', '_method')), ['expectedVersion', 'artifactId']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'artifactId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/']]);
        $return = '/resumes/'.$id.'/drafts/'.$locale;
        try {
            $pdfs->replace($request->user(), SessionContext::fromRequest($request), $id, $locale, (int) $data['expectedVersion'], $data['artifactId']);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || ! in_array($exception->getStatusCode(), [409, 422], true)) {
                throw $exception;
            }

            return redirect($return)->withErrors(['uploadedPdf' => $exception->getMessage() ?: 'Your previous PDF is unchanged. Reload and review your selection.']);
        }

        return $request->expectsJson() ? response()->json(['saved' => true]) : redirect($return)->with('status', 'Your uploaded PDF selection is saved. Earlier files remain private and unchanged.');
    }
}
