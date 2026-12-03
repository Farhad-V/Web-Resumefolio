<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\User;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;

class PrivateMedia
{
    public function __construct(private ArtifactContent $content, private ResumeDrafts $drafts) {}

    public function usable(User $owner, string $id, bool $lock = false): Artifact
    {
        return Artifact::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $owner->id)->where('state', 'usable')
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function resolve(User $owner, SessionContext $context, string $id, bool $content, ?string $resumeId = null, ?string $locale = null): array
    {
        return DB::transaction(function () use ($owner, $context, $id, $content, $resumeId, $locale) {
            $actor = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            abort_unless($context->admitted($actor), 403);
            if ($resumeId !== null) {
                $resume = $this->drafts->owned($actor, $resumeId, true);
                $this->drafts->draft($resume, (string) $locale, true);
                abort_unless(DB::table('resume_artifacts')->where('resume_id', $resume->id)->where('owner_id', $actor->id)->where('locale', $locale)
                    ->where('purpose', 'selected_media')->where('artifact_id', DomainUuid::bytes($id))->exists(), 404);
            }
            $artifact = $this->usable($actor, $id, true);
            $streamed = str_starts_with($artifact->detected_mime, 'audio/') || str_starts_with($artifact->detected_mime, 'video/');
            $body = $content ? ($streamed ? $this->content->verified($artifact) : $this->content->read($artifact)) : '';
            // Recheck request-scoped revocation after resolving/reading, before emission.
            abort_unless($context->admitted($actor), 403);

            return ['artifact' => $artifact, 'body' => $body];
        });
    }
}
