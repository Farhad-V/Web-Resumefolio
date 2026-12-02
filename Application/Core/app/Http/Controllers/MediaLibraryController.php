<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Services\StorageReservations;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MediaLibraryController extends Controller
{
    public function index(Request $request)
    {
        $owner = $request->user()->getKey();
        $page = Artifact::query()->where('owner_id', $owner)->where('state', 'usable')->orderByDesc('id')->simplePaginate(20);
        $pending = StorageReservation::query()->where('owner_id', $owner)->where('category', 'text')->whereIn('state', ['reserved', 'receiving', 'finalized', 'uncertain']);

        return Inertia::render('MediaLibrary', ['artifacts' => $page->getCollection()->map->publicData(),
            'csrfToken' => Inertia::always(fn () => csrf_token()),
            'pagination' => ['previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'pendingCount' => (clone $pending)->count(), 'pending' => $pending->orderByDesc('id')->limit(20)->get()->map->publicData(),
            'textLimitBytes' => config('storage_admission.file_bytes.text')]);
    }

    public function store(Request $request, StorageReservations $reservations)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['reservationId', 'expectedVersion', 'name', 'locale']) === [], 422);
        $data = $request->validate(['reservationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'],
            'expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'name' => ['required', 'string', 'max:120', 'regex:/\A[^\/\\\\\x00-\x1f\x7f]+\.(?:txt|md)\z/iu'], 'locale' => ['present', 'nullable', 'in:en,de']]);
        $result = $reservations->admitText($request->user(), SessionContext::fromRequest($request), $data['reservationId'], (int) $data['expectedVersion'], $data['name'], $data['locale']);

        return response()->json(['artifact' => $result['artifact']], $result['created'] ? 201 : 200);
    }
}
