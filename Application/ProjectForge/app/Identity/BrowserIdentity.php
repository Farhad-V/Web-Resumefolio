<?php

namespace App\Identity;

use App\Models\IdentityActor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class BrowserIdentity
{
    public function current(Request $request, CoreIdentity $core): array
    {
        $id = $request->session()->get('identity.actor');
        abort_unless(is_string($id) && Uuid::isValid($id), 401);
        $session = DB::table('identity_sessions')->where('session_hash', hash('sha256', $request->session()->getId(), true))->first();
        abort_unless($session && now()->lt($session->expires_at) && hash_equals($session->actor_id, Uuid::fromString($id)->getBytes()), 401);
        $actor = IdentityActor::query()->whereKey($session->actor_id)->first();
        abort_unless($actor && $actor->active && $actor->issuer === config('identity.issuer'), 401);
        $access = Crypt::decryptString($session->access_token);
        $core->userInfo($access, $actor->core_subject);

        return [$actor, $access];
    }
}
