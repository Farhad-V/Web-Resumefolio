<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\StorageReservations;
use App\Support\DomainUuid;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FinalizeSubmissionReferences implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public string $ownerId, public string $captureId) {}

    public function handle(StorageReservations $storage): void
    {
        $owner = User::query()->findOrFail(DomainUuid::bytes($this->ownerId));
        $storage->finalizeSubmissionOutbox($owner, $this->captureId);
    }
}
