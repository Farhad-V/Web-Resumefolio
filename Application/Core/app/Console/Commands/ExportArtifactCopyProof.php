<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StorageReservations;
use App\Support\CopyRecoveryTarget;
use App\Support\DomainUuid;
use Illuminate\Console\Command;
use Ramsey\Uuid\Uuid;

class ExportArtifactCopyProof extends Command
{
    protected $signature = 'storage:copy-proof {owner} {artifact} {--snapshot=} {--environment=} {--database=}';

    protected $description = 'Export authenticated evidence from a currently verified artifact; guarded local/test only';

    public function handle(StorageReservations $storage): int
    {
        if (! CopyRecoveryTarget::recognized($this->option('environment'), $this->option('database')) || ! is_string($this->option('snapshot')) || ! Uuid::isValid($this->option('snapshot'))) {
            $this->error('Supply a recognized local/test target and snapshot UUID.');

            return self::FAILURE;
        }
        $owner = User::query()->findOrFail(DomainUuid::bytes($this->argument('owner')));
        $artifact = (string) Uuid::fromBytes(DomainUuid::bytes($this->argument('artifact')));
        $proof = $storage->artifactCopyProof($owner, $artifact, $this->option('snapshot'));
        $this->line(json_encode(['proof' => $proof], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
