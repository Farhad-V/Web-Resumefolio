<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneSessionRevocations extends Command
{
    protected $signature = 'core:prune-session-revocations';

    protected $description = 'Remove revocation tombstones older than the maximum possible session lifetime';

    public function handle(): int
    {
        DB::table('session_revocations')->where('expires_at', '<=', now())->delete();
        $this->info('Expired session revocations removed.');

        return self::SUCCESS;
    }
}
