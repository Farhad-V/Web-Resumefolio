<?php

namespace App\Http\Controllers;

use App\Identity\ActorKeys;

class ActorJwksController extends Controller
{
    public function show(ActorKeys $keys)
    {
        abort_unless(config('identity.enabled'), 404);

        return response()->json($keys->publicKeys())->withHeaders([
            'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
