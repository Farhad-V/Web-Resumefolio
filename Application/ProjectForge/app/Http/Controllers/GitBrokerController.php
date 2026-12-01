<?php

namespace App\Http\Controllers;

use App\Identity\CoreIdentity;
use App\Services\GitAuthority;
use App\Services\GitNativeAdmission;
use Illuminate\Http\Request;

class GitBrokerController extends Controller
{
    private function broker(Request $request): void
    {
        $secret = config('git_storage.service_secret');
        abort_unless(is_string($secret) && strlen($secret) >= 32 && hash_equals($secret, (string) $request->header('X-Git-Ledger-Service')), 401);
    }

    public function admit(Request $request, GitAuthority $authority, CoreIdentity $core, GitNativeAdmission $native)
    {
        $this->broker($request);
        abort_unless(array_diff(array_keys($request->all()), ['operationId', 'repositoryId', 'beforeBytes', 'growthBytes']) === [], 422);
        $request->validate(['operationId' => 'required|string|uuid', 'repositoryId' => 'required|string|uuid',
            'beforeBytes' => 'required|integer|min:0|max:536870912', 'growthBytes' => 'required|integer|min:1024|max:536870912']);
        abort_unless($request->getUser() === 'git', 401);
        $authority->authorize((string) $request->getPassword(), $request->input('repositoryId'), 'write', $core);
        $ticket = $native->issue($request->input('operationId'), $request->input('repositoryId'), (int) $request->input('beforeBytes'), (int) $request->input('growthBytes'));

        return response()->json(['data' => $ticket], 201)->header('Cache-Control', 'no-store');
    }

    public function finish(Request $request, GitNativeAdmission $native)
    {
        $this->broker($request);

        return response()->json(['data' => $native->finish($request->all())])->header('Cache-Control', 'no-store');
    }
}
