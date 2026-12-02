<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\StorageReservation;
use App\Models\User;
use Closure;
use Throwable;

class StorageContentReceiver
{
    public function __construct(private StorageReservations $reservations, private StorageCapacity $capacity) {}

    /** @param resource $source */
    public function receive(User $actor, SessionContext $context, string $id, $source, ?int $declared, ?Closure $complete = null): StorageReservation
    {
        $slot = $this->capacity->acquireReceiver();
        try {
            return $this->receiveOwned($actor, $context, $id, $source, $declared, $complete);
        } finally {
            fclose($slot);
        }
    }

    /** @param resource $source */
    private function receiveOwned(User $actor, SessionContext $context, string $id, $source, ?int $declared, ?Closure $complete): StorageReservation
    {
        $receipt = $this->reservations->beginReceive($actor, $context, $id, $declared);
        $created = false;
        $file = null;
        try {
            $file = $this->capacity->createTemporary($receipt['reservation']->temporaryKey());
            $created = true;
            $this->reservations->claimReceivedPayload($actor, $context, $id, $receipt['token'], $file);
            $bytes = 0;
            $deadline = hrtime(true) + 30_000_000_000;
            while (! feof($source)) {
                abort_if(hrtime(true) >= $deadline, 408, 'Receiving content timed out.');
                $chunk = fread($source, 65536);
                abort_if(hrtime(true) >= $deadline, 408, 'Receiving content timed out.');
                abort_unless(is_string($chunk), 503, 'Content could not be read.');
                if ($chunk === '' && ! feof($source)) {
                    abort(503, 'Content could not be read.');
                }
                $bytes += strlen($chunk);
                abort_if($bytes > $receipt['reservation']->bytes || ($declared !== null && $bytes > $declared), 413, 'Content exceeds its allowance.');
                $this->reservations->writeReceivedChunk($actor, $context, $id, $receipt['token'], $file, $chunk);
            }
            abort_unless($bytes > 0 && ($declared === null || $bytes === $declared), 422, 'Content is empty or incomplete.');
            fclose($file);
            $file = null;

            return $this->reservations->finishReceive($actor, $context, $id, $receipt['token'], $complete);
        } catch (Throwable $exception) {
            if (is_resource($file)) {
                fclose($file);
            }
            // If cleanup fails, the receiving/uncertain row keeps its allowance.
            $this->reservations->abortReceive($actor, $id, $receipt['token'], $created);
            throw $exception;
        }
    }
}
