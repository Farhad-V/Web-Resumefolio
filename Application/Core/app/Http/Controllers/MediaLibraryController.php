<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\StorageReservation;
use App\Models\YoutubeLink;
use App\Services\PrivateAv;
use App\Services\PrivateImages;
use App\Services\PrivatePdfs;
use App\Services\StorageReservations;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MediaLibraryController extends Controller
{
    public function av(Request $request, PrivateAv $media)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['reservationId', 'expectedVersion', 'name', 'locale']) === [], 422);
        $data = $request->validate(['reservationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'],
            'expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'name' => ['required', 'string', 'max:120', 'regex:/\A[^\/\\\\\x00-\x1f\x7f]+\.(?:mp3|mp4|webm)\z/iu'], 'locale' => ['present', 'nullable', 'in:en,de']]);
        $result = $media->admit($request->user(), SessionContext::fromRequest($request), $data['reservationId'], (int) $data['expectedVersion'], $data['name'], $data['locale']);

        return response()->json(['artifact' => $result['artifact']], $result['created'] ? 201 : 200);
    }

    public function pdf(Request $request, PrivatePdfs $pdfs)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['reservationId', 'expectedVersion', 'name', 'locale']) === [], 422);
        $data = $request->validate(['reservationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'],
            'expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'name' => ['required', 'string', 'max:120', 'regex:/\A[^\/\\\\\x00-\x1f\x7f]+\.pdf\z/iu'], 'locale' => ['present', 'nullable', 'in:en,de']]);
        $result = $pdfs->admit($request->user(), SessionContext::fromRequest($request), $data['reservationId'], (int) $data['expectedVersion'], $data['name'], $data['locale']);

        return response()->json(['artifact' => $result['artifact']], $result['created'] ? 201 : 200);
    }

    public function retirement(Request $request, StorageReservations $reservations, string $artifactId)
    {
        $apply = $request->isMethod('post');
        abort_unless(array_diff(array_keys($request->except('_token')), $apply ? ['expectedVersion'] : []) === [], 422);
        $data = $apply ? $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740989']]) : [];

        return response()->json($reservations->retireArtifact($request->user(), SessionContext::fromRequest($request), $artifactId, $apply ? (int) $data['expectedVersion'] : null, $apply));
    }

    public function index(Request $request)
    {
        $owner = $request->user()->getKey();
        $page = Artifact::query()->where('owner_id', $owner)->where('state', 'usable')->orderByDesc('id')->simplePaginate(20);
        $pending = StorageReservation::query()->where('owner_id', $owner)->whereIn('category', ['text', 'image', 'pdf', 'audio', 'video'])->whereIn('state', ['reserved', 'receiving', 'finalized', 'uncertain'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('image_admissions')->whereColumn('output_reservation_id', 'storage_reservations.id'));
        $images = Artifact::query()->where('owner_id', $owner)->whereIn('state', ['quarantined', 'failed'])->where(fn ($query) => $query->where('detected_mime', 'like', 'image/%')->orWhere('detected_mime', 'application/pdf')->orWhere('detected_mime', 'like', 'audio/%')->orWhere('detected_mime', 'like', 'video/%'));
        $retirements = Artifact::query()->where('owner_id', $owner)->whereIn('state', ['deleting', 'deleted'])->orderByDesc('updated_at')->limit(20)->get();

        return Inertia::render('MediaLibrary', ['artifacts' => $page->getCollection()->map->publicData(),
            'youtubeLinks' => YoutubeLink::query()->where('owner_id', $owner)->where('state', 'saved')->orderByDesc('id')->get()->map->publicData(),
            'csrfToken' => Inertia::always(fn () => csrf_token()),
            'pagination' => ['previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'pendingCount' => (clone $pending)->count(), 'pending' => $pending->orderByDesc('id')->limit(20)->get()->map->publicData(),
            'imageAttemptCount' => (clone $images)->count(), 'imageAttempts' => $images->orderByDesc('id')->limit(20)->get()->map->publicData(),
            'retirements' => $retirements->map->publicData(),
            'audioLimitBytes' => config('storage_admission.file_bytes.audio'), 'videoLimitBytes' => config('storage_admission.file_bytes.video'),
            'pdfLimitBytes' => config('storage_admission.file_bytes.pdf'), 'imageLimitBytes' => config('storage_admission.file_bytes.image'), 'textLimitBytes' => config('storage_admission.file_bytes.text')]);
    }

    public function image(Request $request, PrivateImages $images)
    {
        abort_unless(array_diff(array_keys($request->except('_token')), ['reservationId', 'expectedVersion', 'name', 'locale']) === [], 422);
        $data = $request->validate(['reservationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'],
            'expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'name' => ['required', 'string', 'max:120', 'regex:/\A[^\/\\\\\x00-\x1f\x7f]+\.(?:jpg|jpeg|png|webp)\z/iu'], 'locale' => ['present', 'nullable', 'in:en,de']]);
        $result = $images->admit($request->user(), SessionContext::fromRequest($request), $data['reservationId'], (int) $data['expectedVersion'], $data['name'], $data['locale']);

        return response()->json(['artifact' => $result['artifact']], $result['created'] ? 201 : 200);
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
