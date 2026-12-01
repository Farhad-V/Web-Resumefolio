<?php

namespace App\Http\Controllers;

use App\Identity\CoreIdentity;
use App\Services\GitAuthority;
use App\Services\GitStorageLedger;
use Illuminate\Http\Request;

class GitStorageController extends Controller
{
    public function handle(Request $request, GitStorageLedger $ledger, GitAuthority $authority, CoreIdentity $core)
    {
        $secret = config('git_storage.service_secret');
        abort_unless(is_string($secret) && strlen($secret) >= 32 && hash_equals($secret, (string) $request->header('X-Git-Ledger-Service')), 401);
        $request->validate(['action' => 'required|string|in:reserve,uncertain,settle', 'operationId' => 'required|string|uuid']);
        $action = $request->input('action');
        $allowed = match ($action) {
            'reserve' => ['action', 'operationId', 'repositoryId', 'beforeBytes', 'growthBytes'],
            'uncertain' => ['action', 'operationId', 'expectedVersion'],
            'settle' => ['action', 'operationId', 'expectedVersion', 'afterBytes', 'cleanupConfirmed'],
            default => abort(422),
        };
        abort_unless(array_diff(array_keys($request->all()), $allowed) === [], 422);
        $status = 200;
        if ($action === 'reserve') {
            $request->validate(['repositoryId' => 'required|string|uuid', 'beforeBytes' => 'required|integer|min:0|max:536870912', 'growthBytes' => 'required|integer|min:1|max:536870912']);
            abort_unless($request->getUser() === 'git', 401);
            $authority->authorize((string) $request->getPassword(), $request->input('repositoryId'), 'write', $core);
            $result = $ledger->reserve($request->input('operationId'), $request->input('repositoryId'), (int) $request->input('beforeBytes'), (int) $request->input('growthBytes'));
        } else {
            $request->validate(['expectedVersion' => 'required|integer|min:1|max:9007199254740991']);
            if ($action === 'uncertain') {
                $result = $ledger->uncertain($request->input('operationId'), (int) $request->input('expectedVersion'));
            } else {
                $request->validate(['afterBytes' => 'required|integer|min:0|max:3221225472', 'cleanupConfirmed' => 'required|boolean']);
                $result = $ledger->settle($request->input('operationId'), (int) $request->input('expectedVersion'), (int) $request->input('afterBytes'), $request->boolean('cleanupConfirmed'));
                $status = $result['state'] === 'settled' ? 200 : 503;
            }
        }

        return response()->json(['data' => $result], $status)->header('Cache-Control', 'no-store');
    }
}
