<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\PrivateYoutube;
use Illuminate\Http\Request;
use Inertia\Inertia;

class YoutubeLinkController extends Controller
{
    public function store(Request $request, PrivateYoutube $links)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['url', 'name', 'locale']) === [], 422);
        $data = $request->validate(['url' => ['required', 'string', 'max:2048'], 'name' => ['required', 'string', 'max:120', 'regex:/\A[^\x00-\x1f\x7f]+\z/u'], 'locale' => ['present', 'nullable', 'in:en,de']]);
        $result = $links->save($request->user(), SessionContext::fromRequest($request), $data['url'], $data['name'], $data['locale']);

        return response()->json(['link' => $result['link']], $result['created'] ? 201 : 200);
    }

    public function show(Request $request, PrivateYoutube $links, string $linkId)
    {
        return Inertia::render('YoutubePreview', ['link' => $links->resolve($request->user(), SessionContext::fromRequest($request), $linkId)]);
    }

    public function draft(Request $request, PrivateYoutube $links, string $id, string $locale, string $linkId)
    {
        return Inertia::render('YoutubePreview', ['link' => $links->resolve($request->user(), SessionContext::fromRequest($request), $linkId, $id, $locale)]);
    }

    public function retire(Request $request, PrivateYoutube $links, string $linkId)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['expectedVersion']) === [], 422);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740990']]);

        return response()->json(['link' => $links->retire($request->user(), SessionContext::fromRequest($request), $linkId, (int) $data['expectedVersion'])]);
    }
}
