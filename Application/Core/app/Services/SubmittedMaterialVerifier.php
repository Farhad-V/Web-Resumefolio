<?php

namespace App\Services;

use App\Models\Artifact;
use App\Support\DomainUuid;

class SubmittedMaterialVerifier
{
    public function verify(string $owner, array $files): void
    {
        foreach ($files as $file) {
            $artifact = Artifact::query()->whereKey(DomainUuid::bytes($file['id']))->where('owner_id', $owner)->firstOrFail();
            abort_unless(bin2hex($artifact->sha256) === $file['sha256'] && (int) $artifact->size_bytes === $file['bytes'], 409);
            fclose(app(ArtifactContent::class)->verified($artifact));
        }
    }
}
