<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class UploadedDraftPdfs
{
    public function __construct(private ResumeDrafts $drafts, private ArtifactContent $content) {}

    public function summary(ResumeDraft $draft): array
    {
        $current = DB::table('resume_artifacts')->where('resume_id', $draft->resume_id)->where('owner_id', $draft->owner_id)
            ->where('locale', $draft->locale)->where('purpose', 'uploaded_pdf')->value('artifact_id');
        $history = DB::table('uploaded_draft_pdfs as saved')->join('artifacts as artifact', 'artifact.id', '=', 'saved.artifact_id')
            ->where('saved.owner_id', $draft->owner_id)->where('saved.draft_id', $draft->id)->orderByDesc('saved.draft_version')->limit(100)
            ->get(['saved.id', 'saved.artifact_id', 'saved.draft_version', 'artifact.name', 'artifact.state'])->map(fn ($row, $index) => [
                'id' => (string) Uuid::fromBytes($row->id), 'artifactId' => (string) Uuid::fromBytes($row->artifact_id), 'version' => (int) $row->draft_version,
                'name' => $row->name, 'available' => $row->state === 'usable', 'current' => $index === 0 && $row->artifact_id === $current])->all();

        return ['current' => collect($history)->firstWhere('current', true), 'history' => $history];
    }

    public function replace(User $owner, SessionContext $context, string $id, string $locale, int $version, string $artifactId): void
    {
        DB::transaction(function () use ($owner, $context, $id, $locale, $version, $artifactId) {
            // Same actor -> resume -> draft -> artifact order as draft media selection.
            $actor = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            abort_unless($context->admitted($actor), 403);
            $draft = $this->drafts->draft($this->drafts->owned($actor, $id, true), $locale, true);
            abort_unless((int) $draft->version === $version && $version < 9007199254740991, 409, 'This draft changed. Reload before replacing its PDF.');
            $artifact = Artifact::query()->whereKey(DomainUuid::bytes($artifactId))->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($artifact->state === 'usable' && $artifact->detected_mime === 'application/pdf' && $artifact->locale === $locale, 422, 'Select a validated uploaded PDF labelled for this language.');
            abort_if(DB::table('generated_draft_pdfs')->where('reservation_id', $artifact->reservation_id)->exists()
                || DB::table('generated_publication_pdfs')->where('reservation_id', $artifact->reservation_id)->exists(), 422, 'Generated PDFs cannot be relabelled as uploaded PDFs.');
            fclose($this->content->verified($artifact));
            $selection = DB::table('resume_artifacts')->where('resume_id', $draft->resume_id)->where('owner_id', $actor->id)->where('locale', $locale)->where('purpose', 'uploaded_pdf');
            $current = (clone $selection)->value('artifact_id');
            if ($current === $artifact->id) {
                return;
            }
            $saved = Uuid::uuid7()->getBytes();
            DB::table('uploaded_draft_pdfs')->insert(['id' => $saved, 'owner_id' => $actor->id, 'draft_id' => $draft->id, 'artifact_id' => $artifact->id, 'draft_version' => $version + 1, 'created_at' => now()]);
            DB::table('storage_references')->insert(['reservation_id' => $artifact->reservation_id, 'owner_id' => $actor->id, 'consumer_type' => 'rendition', 'consumer_id' => $saved, 'created_at' => now()]);
            $selection->delete();
            DB::table('resume_artifacts')->insert(['resume_id' => $draft->resume_id, 'owner_id' => $actor->id, 'locale' => $locale, 'purpose' => 'uploaded_pdf', 'position' => 0, 'artifact_id' => $artifact->id, 'created_at' => now(), 'updated_at' => now()]);
            $draft->forceFill(['version' => $version + 1])->save();
            IdentityAudit::record('resume.uploaded_pdf_selected', $actor, null, ['selection_id' => (string) Uuid::fromBytes($saved), 'version' => $version + 1, 'locale' => $locale]);
        });
    }
}
