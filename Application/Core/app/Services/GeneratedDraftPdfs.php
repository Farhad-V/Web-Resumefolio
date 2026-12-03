<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\User;
use Throwable;

class GeneratedDraftPdfs
{
    public function __construct(private StorageReservations $reservations, private StorageCapacity $capacity, private StorageContentReceiver $receiver,
        private PrivatePdfs $pdfs, private DraftPdfRenderer $renderer) {}

    public function generate(User $owner, SessionContext $context, string $id, string $locale, int $version, string $operation): array
    {
        $receipt = $this->reservations->beginDraftPdf($owner, $context, $id, $locale, $version, $operation);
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
                'draft-'.$locale.'-v'.$version.'-'.$receipt['id'].'.pdf', $locale)['artifact'];

            return ['created' => true, 'rendition' => $this->reservations->finishDraftPdf($owner, $context, $receipt, $artifact['id'])];
        } catch (Throwable $exception) {
            $this->reservations->finishDraftPdf($owner, null, $receipt, null);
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
