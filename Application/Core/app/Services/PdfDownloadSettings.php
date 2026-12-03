<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\GeneratedDraftPdf;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Support\IdentityAudit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class PdfDownloadSettings
{
    public const MODES = ['neither' => [false, false], 'generated' => [true, false], 'uploaded' => [false, true], 'both' => [true, true]];

    private function query(ResumeDraft $draft): Builder
    {
        return DB::table('resume_download_settings')->where('resume_id', $draft->resume_id)->where('locale', $draft->locale)->where('owner_id', $draft->owner_id);
    }

    public function summary(ResumeDraft $draft): array
    {
        $row = $this->query($draft)->first();
        $flags = [(bool) ($row->generated_enabled ?? false), (bool) ($row->uploaded_enabled ?? false)];
        $result = ['version' => (int) ($row->version ?? 1), 'mode' => array_search($flags, self::MODES, true)];
        foreach (['generated', 'uploaded'] as $index => $variant) {
            $result[$variant] = $flags[$index] ? $this->candidate($draft, $variant) : ['state' => 'disabled', 'artifactId' => null];
        }

        return $result;
    }

    private function candidate(ResumeDraft $draft, string $variant): array
    {
        if ($variant === 'generated') {
            $rows = GeneratedDraftPdf::query()->where('owner_id', $draft->owner_id)->where('draft_id', $draft->id)->where('source_version', $draft->version);
            $ready = (clone $rows)->where('state', 'available')->orderByDesc('id')->first();
            if ($ready) {
                return ['state' => 'available', 'artifactId' => (string) Uuid::fromBytes($ready->artifact_id)];
            }
            $latest = $rows->orderByDesc('id')->first();

            return ['state' => $latest->state ?? (GeneratedDraftPdf::query()->where('owner_id', $draft->owner_id)->where('draft_id', $draft->id)->where('state', 'available')->exists() ? 'stale' : 'missing'), 'artifactId' => null];
        }
        $id = DB::table('resume_artifacts')->where('resume_id', $draft->resume_id)->where('owner_id', $draft->owner_id)->where('locale', $draft->locale)->where('purpose', 'uploaded_pdf')->value('artifact_id');

        return ['state' => $id === null ? 'missing' : 'available', 'artifactId' => $id === null ? null : (string) Uuid::fromBytes($id)];
    }

    public function permitted(ResumeDraft $draft, string $variant, string $artifactId): void
    {
        abort_unless(in_array($variant, ['generated', 'uploaded'], true), 404);
        $selected = $this->summary($draft)[$variant];
        abort_unless($selected['state'] === 'available' && $selected['artifactId'] === $artifactId, 404);
    }

    public function save(User $owner, SessionContext $context, string $id, string $locale, int $version, int $draftVersion, string $mode): void
    {
        DB::transaction(function () use ($owner, $context, $id, $locale, $version, $draftVersion, $mode) {
            $actor = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            abort_unless($context->admitted($actor), 403);
            $drafts = app(ResumeDrafts::class);
            $draft = $drafts->draft($drafts->owned($actor, $id, true), $locale, true);
            $row = $this->query($draft)->lockForUpdate()->first();
            abort_unless((int) $draft->version === $draftVersion && (int) ($row->version ?? 1) === $version && $version < 9007199254740991, 409, 'This draft or its download choices changed. Reload before saving.');
            abort_unless(isset(self::MODES[$mode]), 422);
            [$generated, $uploaded] = self::MODES[$mode];
            if ((bool) ($row->generated_enabled ?? false) === $generated && (bool) ($row->uploaded_enabled ?? false) === $uploaded) {
                return;
            }
            $this->query($draft)->updateOrInsert(['resume_id' => $draft->resume_id, 'locale' => $locale], ['owner_id' => $actor->id, 'generated_enabled' => $generated, 'uploaded_enabled' => $uploaded, 'version' => $version + 1]);
            IdentityAudit::record('resume.pdf_download_choices_saved', $actor, null, ['resume_id' => $id, 'locale' => $locale, 'mode' => $mode, 'version' => $version + 1]);
        });
    }
}
