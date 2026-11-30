<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\Profile;
use App\Services\PrivateProfiles;
use App\Support\DomainUuid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProfileController extends Controller
{
    public function show(Request $request, ?string $profileId = null)
    {
        $query = Profile::query()->where('owner_id', $request->user()->getKey());
        if ($profileId !== null) {
            $query->whereKey(DomainUuid::bytes($profileId));
        }
        $profile = $query->firstOrFail();
        Gate::authorize('view', $profile);

        return Inertia::render('PrivateProfile', ['profile' => ['id' => (string) Uuid::fromBytes($profile->id), 'version' => (int) $profile->version, 'entries' => $profile->content_json['entries']]]);
    }

    public function update(Request $request, string $profileId, PrivateProfiles $profiles)
    {
        $owned = Profile::query()->whereKey(DomainUuid::bytes($profileId))->where('owner_id', $request->user()->getKey())->firstOrFail();
        Gate::authorize('update', $owned);
        $data = $request->validate([
            'expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'entries' => ['present', 'array', 'list', 'max:100'],
            'entries.*' => ['required', 'array:id,text'],
            'entries.*.id' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/'],
            'entries.*.text' => ['required', 'string', 'max:2000'],
        ]);
        abort_unless(array_diff(array_keys($request->except('_token', '_method')), ['expectedVersion', 'entries']) === [], 422);
        try {
            $profiles->update($request->user(), $profileId, (int) $data['expectedVersion'], $data['entries'], SessionContext::fromRequest($request));
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors(['expectedVersion' => 'This profile changed. Your unsaved entries remain here; reload the saved profile before trying again.']);
        }

        return redirect('/profiles/'.$profileId)->with('status', 'Your private profile was saved.');
    }
}
