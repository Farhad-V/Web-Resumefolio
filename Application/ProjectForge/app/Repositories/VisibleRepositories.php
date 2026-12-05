<?php

namespace App\Repositories;

use App\Models\IdentityActor;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class VisibleRepositories
{
    public function query(IdentityActor $actor): Builder
    {
        return DB::table('repositories as r')->join('repository_grants as g', 'g.repository_id', '=', 'r.id')
            ->where('g.user_id', $actor->id)->whereIn('g.role', ['reader', 'writer', 'owner'])->where('r.state', 'active');
    }
}
