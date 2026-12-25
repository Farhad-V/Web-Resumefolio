<?php

namespace App\Http\Controllers;

use App\Identity\BrowserIdentity;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Services\RepositoryMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class RepositoryMembershipController
{
    private function actor(Request $request, CoreIdentity $core): IdentityActor
    {
        try {
            [$actor] = app(BrowserIdentity::class)->current($request, $core);

            return $actor;
        } catch (Throwable $e) {
            DB::table('identity_sessions')
                ->where('session_hash', hash('sha256', $request->session()->getId(), true))->delete();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw $e;
        }
    }

    public function index(Request $request, CoreIdentity $core, string $repository)
    {
        return app(RepositoryMembership::class)->read($request, $this->actor($request, $core), $repository);
    }

    public function update(Request $request, CoreIdentity $core, string $repository, string $member)
    {
        return app(RepositoryMembership::class)->update($request, $this->actor($request, $core), $repository, $member);
    }
}
