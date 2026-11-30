<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\StorageReservation;
use App\Services\StorageContentReceiver;
use App\Services\StorageReservations;
use Illuminate\Http\Request;

class StorageReservationController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(['reservations' => StorageReservation::query()->where('owner_id', $request->user()->id)->orderByDesc('id')->limit(100)->get()->map->publicData()]);
    }

    public function store(Request $request, StorageReservations $reservations)
    {
        $data = $request->validate(['operationId' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'],
            'category' => ['required', 'in:video,audio,pdf,image,text'], 'bytes' => ['required', 'integer', 'min:1', 'max:262144000']]);
        abort_unless(array_diff(array_keys($request->except('_token')), ['operationId', 'category', 'bytes']) === [], 422);
        $row = $reservations->reserve($request->user(), SessionContext::fromRequest($request), $data['operationId'], $data['category'], (int) $data['bytes']);

        return response()->json(['reservation' => $row->publicData()]);
    }

    public function destroy(Request $request, string $id, StorageReservations $reservations)
    {
        abort_unless($request->except('_token', '_method') === [], 422);
        $row = $reservations->release($request->user(), SessionContext::fromRequest($request), $id);

        return response()->json(['reservation' => $row->publicData()]);
    }

    public function content(Request $request, string $id, StorageContentReceiver $receiver)
    {
        $source = $request->getContent(true);
        $length = $request->header('Content-Length');
        $row = $receiver->receive($request->user(), SessionContext::fromRequest($request), $id, $source, $length === null ? null : (int) $length);

        return response()->json(['reservation' => $row->publicData(), 'contentState' => 'quarantined']);
    }

    public function reconciliation(Request $request, string $id, StorageReservations $reservations)
    {
        $apply = $request->isMethod('post');
        abort_unless(array_diff(array_keys($request->except('_token')), $apply ? ['version'] : []) === [], 422);
        $data = $apply ? $request->validate(['version' => ['required', 'integer', 'min:1', 'max:9007199254740991']]) : [];

        return response()->json($reservations->reconcile($request->user(), SessionContext::fromRequest($request), $id, $apply ? (int) $data['version'] : null, $apply));
    }
}
