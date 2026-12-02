<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\User;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;
use Throwable;

class PrivateImages
{
    public function __construct(private StorageReservations $reservations, private StorageCapacity $capacity, private StorageContentReceiver $receiver, private ImageNormalizer $normalizer) {}

    public function admit(User $actor, SessionContext $context, string $id, int $version, string $name, ?string $locale): array
    {
        $slot = $this->capacity->acquireImageProcessor();
        $receipt = null;
        $input = null;
        $encoded = null;
        try {
            $receipt = $this->reservations->beginImage($actor, $context, $id, $version, $name, $locale);
            if ($receipt['complete']) {
                return ['artifact' => $receipt['artifact'], 'created' => false];
            }
            $input = $this->capacity->readTemporary($receipt['sourceKey'], $receipt['sourceIdentity']);
            $result = $this->normalizer->normalize($input, $receipt['sourceHash']);
            abort_unless($result['mime'] === $receipt['header']['mime'] && (($result['width'] === $receipt['header']['width'] && $result['height'] === $receipt['header']['height']) || ($result['height'] === $receipt['header']['width'] && $result['width'] === $receipt['header']['height'])), 422, 'Normalized image dimensions or format changed unexpectedly.');
            $body = $result['body'];
            abort_unless(strlen($body) > 0 && strlen($body) <= $receipt['outputBytes'], 422, 'The normalized image exceeds the current image limit.');
            $normalized = ['sha256' => hash('sha256', $body, true), 'mime' => $result['mime'], 'width' => $result['width'], 'height' => $result['height']];
            $encoded = fopen('php://memory', 'w+b');
            abort_unless(is_resource($encoded) && fwrite($encoded, $body) === strlen($body) && rewind($encoded), 503, 'Image validation is unavailable.');
            $length = strlen($body);
            unset($body, $result);
            $this->receiver->receive($actor, $context, $receipt['outputId'], $encoded, $length,
                fn ($output, $user) => $this->reservations->completeImage($user, $context, $receipt, $output, $normalized));
            $attempt = DB::table('image_admissions')->where('id', DomainUuid::bytes($receipt['attemptId']))->where('owner_id', $actor->id)->firstOrFail();

            return ['artifact' => Artifact::query()->whereKey($attempt->artifact_id)->where('owner_id', $actor->id)->firstOrFail()->publicData(), 'created' => true];
        } catch (Throwable $e) {
            if ($receipt !== null) {
                // Release only through the ledger's confirmed-cleanup protocol.
                // A failed release stays charged, with no automatic retry.
                try {
                    $this->reservations->release($actor, $context, $receipt['outputId']);
                } catch (Throwable) {
                }
                $this->reservations->failImage($actor, $receipt);
            }
            throw $e;
        } finally {
            foreach ([$input, $encoded, $slot] as $resource) {
                if (is_resource($resource)) {
                    fclose($resource);
                }
            }
        }
    }
}
