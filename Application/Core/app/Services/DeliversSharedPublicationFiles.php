<?php

namespace App\Services;

use App\Models\Artifact;
use App\Models\GeneratedPublicationPdf;
use App\Models\PublicationRevision;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

trait DeliversSharedPublicationFiles
{
    private function sharedArtifact(PublicationRevision $publication, string $id, string $purpose): ?Artifact
    {
        $artifact = Artifact::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $publication->owner_id)->where('state', 'usable')->first();
        if (! $artifact || ($artifact->locale !== null && $artifact->locale !== $publication->locale)
            || ! DB::table('publication_artifacts')->where('publication_id', $publication->id)->where('owner_id', $publication->owner_id)->where('artifact_id', $artifact->id)->where('purpose', $purpose)->exists()) {
            return null;
        }
        if ($purpose === 'generated_pdf') {
            return $artifact->detected_mime === 'application/pdf' && $artifact->locale === $publication->locale ? $artifact : null;
        }
        foreach ($publication->snapshot_json['files'] as $file) {
            if ($file['id'] === $id && $file['purpose'] === $purpose && $file['mime'] === $artifact->detected_mime
                && $file['locale'] === $artifact->locale && $file['name'] === $artifact->name && $file['bytes'] === (int) $artifact->size_bytes && $file['sha256'] === bin2hex($artifact->sha256)) {
                return $artifact;
            }
        }

        return null;
    }

    private function sharedFiles(PublicationRevision $publication): array
    {
        $files = [];
        foreach ($publication->snapshot_json['files'] as $file) {
            // PDF policy applies even if the same PDF was selected as evidence.
            if ($file['purpose'] !== 'selected_media' || ($file['mime'] === 'application/pdf' && ! ResumePresentation::pdfEvidence($publication->snapshot_json, $file['id']))) {
                continue;
            }
            $artifact = $this->sharedArtifact($publication, $file['id'], 'selected_media');
            $files[] = ['name' => $file['name'], 'mime' => $file['mime'], 'state' => $artifact ? 'available' : 'unavailable',
                'url' => $artifact ? '/shared/files/'.$file['id'] : null];
        }

        return $files;
    }

    private function sharedDownloads(PublicationRevision $publication): array
    {
        $snapshot = $publication->snapshot_json;
        $result = [];
        foreach (['generated', 'uploaded'] as $variant) {
            $state = 'disabled';
            $id = null;
            if (in_array($snapshot['downloadMode'], [$variant, 'both'], true)) {
                $state = 'missing';
                if ($variant === 'generated') {
                    $rows = GeneratedPublicationPdf::query()->where('publication_id', $publication->id)->where('owner_id', $publication->owner_id);
                    $ready = (clone $rows)->where('state', 'available')->orderByDesc('id')->first();
                    if ($ready) {
                        $id = (string) Uuid::fromBytes($ready->artifact_id);
                    } else {
                        $state = $rows->orderByDesc('id')->value('state') ?? 'missing';
                    }
                } else {
                    foreach ($snapshot['files'] as $file) {
                        if ($file['purpose'] === 'uploaded_pdf') {
                            $id = $file['id'];
                            break;
                        }
                    }
                }
                if ($id !== null) {
                    $artifact = $this->sharedArtifact($publication, $id, $variant === 'generated' ? 'generated_pdf' : 'uploaded_pdf');
                    $state = $artifact && $artifact->detected_mime === 'application/pdf' && $artifact->locale === $publication->locale ? 'available' : 'unavailable';
                }
            }
            $result[$variant] = ['state' => $state, 'url' => $state === 'available' ? '/shared/pdfs/'.$variant.'/'.$id : null];
        }

        return $result;
    }

    public function file(array $proof, string $id, string $variant): array
    {
        $resolve = function ($row, $publication) use ($id, $variant): Artifact {
            abort_unless($row->files_enabled, 404);
            if ($variant === 'media') {
                $artifact = $this->sharedArtifact($publication, $id, 'selected_media');
                abort_unless($artifact && ($artifact->detected_mime !== 'application/pdf' || ResumePresentation::pdfEvidence($publication->snapshot_json, $id)), 404);
            } else {
                abort_unless(in_array($variant, ['generated', 'uploaded'], true), 404);
                $download = $this->sharedDownloads($publication)[$variant];
                abort_unless($download['state'] === 'available' && $download['url'] === '/shared/pdfs/'.$variant.'/'.$id, 404);
                $artifact = $this->sharedArtifact($publication, $id, $variant === 'generated' ? 'generated_pdf' : 'uploaded_pdf');
                abort_unless($artifact !== null, 404);
            }

            return $artifact;
        };
        $artifact = $this->withViewer($proof, $resolve);
        $body = app(ArtifactContent::class)->verified($artifact);
        try {
            $current = $this->withViewer($proof, $resolve);
            abort_unless($current->id === $artifact->id && $current->sha256 === $artifact->sha256 && $current->storage_key === $artifact->storage_key, 409);

            return ['artifact' => $artifact, 'body' => $body];
        } catch (\Throwable $exception) {
            fclose($body);
            throw $exception;
        }
    }
}
