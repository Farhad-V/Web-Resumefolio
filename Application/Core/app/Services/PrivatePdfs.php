<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use Throwable;

class PrivatePdfs
{
    public function __construct(private StorageReservations $reservations, private StorageCapacity $capacity, private PdfValidator $validator) {}

    public function admit(User $actor, SessionContext $context, string $id, int $version, string $name, ?string $locale): array
    {
        $slot = $this->capacity->acquirePdfProcessor();
        $receipt = null;
        $input = null;
        try {
            $receipt = $this->reservations->beginPdf($actor, $context, $id, $version, $name, $locale);
            if ($receipt['complete']) {
                return ['artifact' => $receipt['artifact'], 'created' => false];
            }
            $input = $this->capacity->readTemporary($receipt['key'], $receipt['identity']);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $input);
            abort_unless(hash_equals($receipt['hash'], hash_final($hash, true)) && rewind($input), 409, 'Quarantined PDF bytes changed.');
            $this->validator->validate($input);

            return ['artifact' => $this->reservations->finishPdf($actor, $context, $receipt, true), 'created' => true];
        } catch (Throwable $exception) {
            if ($receipt !== null) {
                $this->reservations->finishPdf($actor, null, $receipt, false);
            }
            throw $exception;
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            fclose($slot);
        }
    }
}
