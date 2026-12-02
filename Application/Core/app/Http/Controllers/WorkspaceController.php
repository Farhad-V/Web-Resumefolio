<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WorkspaceController extends Controller
{
    public function index(Request $request)
    {
        $profile = Profile::query()->where('owner_id', $request->user()->getKey())->first();
        $count = $profile ? count($profile->content_json['entries']) : null;

        return Inertia::render('Workspace', [
            'canInvite' => $request->user()->is_admin,
            'profileSummary' => ['state' => $count === null ? 'unavailable' : ($count === 0 ? 'empty' : 'ready'), 'entryCount' => $count],
        ]);
    }

    public function section(string $section)
    {
        return Inertia::render('WorkspaceSection', ['section' => $section]);
    }
}
