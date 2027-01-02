<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StorageReservations;
use App\Support\CopyRecoveryTarget;
use App\Support\DomainUuid;
use Illuminate\Console\Command;
use Ramsey\Uuid\Uuid;

class RecoverArtifactCopy extends Command
{
    protected $signature = 'storage:recover-copy {owner} {artifact} {proof-file} {--target=} {--review=} {--preview-token=} {--apply} {--environment=} {--database=}';

    protected $description = 'Preview/apply an authenticated copied artifact in offline local/test recovery mode';

    public function handle(StorageReservations $storage): int
    {
        if (! CopyRecoveryTarget::recognized($this->option('environment'), $this->option('database')) || ! is_string($this->option('target')) || ! is_string($this->option('review'))) {
            $this->error('Refusing an unrecognized recovery target.');

            return self::FAILURE;
        }
        $path = $this->argument('proof-file');
        clearstatcache(true, $path);
        $named = @lstat($path);
        if (! is_array($named) || ($named['mode'] & 0170000) !== 0100000 || $named['nlink'] !== 1 || ($named['mode'] & 0022) !== 0 || $named['size'] < 1 || $named['size'] > 65536) {
            $this->error('Supply a bounded regular non-writable proof file, not a symlink or hard link.');

            return self::FAILURE;
        }
        $file = @fopen($path, 'rb');
        if (! is_resource($file)) {
            return self::FAILURE;
        }
        try {
            $stat = fstat($file);
            abort_unless(is_array($stat) && $stat['dev'] === $named['dev'] && $stat['ino'] === $named['ino'] && $stat['size'] === $named['size'] && $stat['nlink'] === 1, 409);
            $envelope = json_decode(stream_get_contents($file, 65537), true, 16, JSON_THROW_ON_ERROR);
            abort_unless(is_array($envelope) && is_string($envelope['proof'] ?? null), 422);
        } finally {
            fclose($file);
        }
        $owner = User::query()->findOrFail(DomainUuid::bytes($this->argument('owner')));
        $artifact = (string) Uuid::fromBytes(DomainUuid::bytes($this->argument('artifact')));
        $result = $storage->recoverArtifactCopy($owner, $artifact, $envelope['proof'], $this->option('target'), $this->option('preview-token'), (bool) $this->option('apply'), $this->option('review'));
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
