<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use Throwable;

class GeneratedPublicationPdfs
{
    public function __construct(private StorageReservations $reservations, private StorageCapacity $capacity, private StorageContentReceiver $receiver,
        private PrivatePdfs $pdfs, private PublicationPdfRenderer $renderer) {}

    public function generate(User $owner, SessionContext $context, string $id, string $publicationId, string $operation): array
    {
        $existing = $this->reservations->publicationPdfOutcome($owner, $context, $id, $publicationId, $operation);
        if ($existing !== null) {
            return $existing;
        }
        $worker = $this->capacity->acquirePublicationPdfWorker($owner->getAuthIdentifier(), $publicationId);
        try {
            return $this->run($owner, $context, $id, $publicationId, $operation, $worker['identity']);
        } finally {
            fclose($worker['file']);
        }
    }

    private function run(User $owner, SessionContext $context, string $id, string $publicationId, string $operation, string $workerIdentity): array
    {
        $receipt = $this->reservations->beginPublicationPdf($owner, $context, $id, $publicationId, $operation, $workerIdentity);
        if (! $receipt['created']) {
            return $receipt;
        }
        $input = null;
        try {
            $slot = $this->capacity->acquirePdfProcessor();
            try {
                $body = $this->renderer->render($receipt['inputs']);
            } finally {
                fclose($slot);
            }
            $input = tmpfile();
            abort_unless(is_resource($input) && fwrite($input, $body) === strlen($body) && rewind($input), 503, 'The PDF could not be staged.');
            $ticket = $this->receiver->receive($owner, $context, $receipt['reservationId'], $input, strlen($body));
            $artifact = $this->pdfs->admit($owner, $context, $receipt['reservationId'], $ticket->version,
                'publication-'.$receipt['inputs']['locale'].'-'.$receipt['inputs']['version'].'-'.$receipt['id'].'.pdf', $receipt['inputs']['locale'])['artifact'];

            return ['created' => true, 'rendition' => $this->reservations->finishPublicationPdf($owner, $context, $receipt, $artifact['id'])];
        } catch (Throwable $exception) {
            $this->reservations->finishPublicationPdf($owner, null, $receipt, null);
            try {
                // Protected or uncertain bytes remain charged; never force a refund.
                $this->reservations->release($owner, $context, $receipt['reservationId']);
            } catch (Throwable) {
            }
            throw $exception;
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
        }
    }
}
