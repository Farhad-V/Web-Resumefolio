<?php

namespace App\Services;

use App\Models\Artifact;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class ResumeMedia
{
    public function __construct(private ArtifactContent $content) {}

    public function selected(ResumeDraft $draft): array
    {
        return DB::table('resume_artifacts')->where('resume_id', $draft->resume_id)->where('owner_id', $draft->owner_id)->where('locale', $draft->locale)
            ->where('purpose', 'selected_media')->orderBy('position')->pluck('artifact_id')->map(fn ($id) => (string) Uuid::fromBytes($id))->all();
    }

    // Called inside the actor -> resume -> draft transaction; no disk effects or quota changes.
    public function replace(User $actor, ResumeDraft $draft, array $ids): void
    {
        abort_unless(count($ids) <= 20 && count(array_unique($ids)) === count($ids), 422, 'Select up to 20 different files.');
        $binary = array_map(fn ($id) => DomainUuid::bytes($id), $ids);
        $artifacts = Artifact::query()->where('owner_id', $actor->id)->whereIn('id', $binary)->orderBy('id')->lockForUpdate()->get();
        abort_unless($artifacts->count() === count($ids), 422, 'Select files from your private library.');
        foreach ($artifacts as $artifact) {
            abort_unless($artifact->state === 'usable' && ($artifact->locale === null || $artifact->locale === $draft->locale), 422, 'Select usable files matching this draft language, or language-neutral files.');
            fclose($this->content->verified($artifact));
        }
        $previous = DB::table('resume_artifacts')->where('resume_id', $draft->resume_id)->where('owner_id', $actor->id)->where('locale', $draft->locale)->where('purpose', 'selected_media');
        $oldReservations = Artifact::query()->where('owner_id', $actor->id)->whereIn('id', (clone $previous)->pluck('artifact_id'))->pluck('reservation_id');
        $previous->delete();
        DB::table('storage_references')->where('owner_id', $actor->id)->where('consumer_type', 'draft')->where('consumer_id', $draft->id)->whereIn('reservation_id', $oldReservations)->delete();
        foreach ($binary as $position => $id) {
            $artifact = $artifacts->firstWhere('id', $id);
            DB::table('resume_artifacts')->insert(['resume_id' => $draft->resume_id, 'owner_id' => $actor->id, 'artifact_id' => $id, 'locale' => $draft->locale,
                'purpose' => 'selected_media', 'position' => $position, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('storage_references')->insertOrIgnore(['reservation_id' => $artifact->reservation_id, 'owner_id' => $actor->id, 'consumer_type' => 'draft', 'consumer_id' => $draft->id, 'created_at' => now()]);
        }
    }
}
