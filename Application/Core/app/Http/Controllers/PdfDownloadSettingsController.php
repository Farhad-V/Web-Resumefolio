<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\PdfDownloadSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PdfDownloadSettingsController extends Controller
{
    public function update(Request $request, PdfDownloadSettings $settings, string $id, string $locale)
    {
        abort_unless(array_diff(array_keys($request->except('_token', '_method')), ['expectedVersion', 'expectedDraftVersion', 'mode']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'expectedDraftVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'mode' => ['required', Rule::in(array_keys(PdfDownloadSettings::MODES))]]);
        $return = '/resumes/'.$id.'/drafts/'.$locale;
        try {
            $settings->save($request->user(), SessionContext::fromRequest($request), $id, $locale, (int) $data['expectedVersion'], (int) $data['expectedDraftVersion'], $data['mode']);
        } catch (HttpException $exception) {
            if ($request->expectsJson() || $exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect($return)->withErrors(['pdfDownloads' => $exception->getMessage()]);
        }

        return $request->expectsJson() ? response()->json(['saved' => true]) : redirect($return)->with('status', 'PDF download choices saved for this language. Nothing was published.');
    }
}
