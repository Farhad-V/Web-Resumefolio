<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Models\Artifact;
use App\Models\GeneratedDraftPdf;
use App\Models\Profile;
use App\Models\Resume;
use App\Models\ResumeDraft;
use App\Models\YoutubeLink;
use App\Services\PdfDownloadSettings;
use App\Services\PrivateYoutube;
use App\Services\ResumeDrafts;
use App\Services\ResumeMedia;
use App\Services\UploadedDraftPdfs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ResumeDraftController extends Controller
{
    public function index(Request $request)
    {
        $resumes = Resume::query()->where('owner_id', $request->user()->getKey())->whereNull('deleted_at')->whereNull('archived_at')->orderByDesc('id')->limit(100)->get();
        $drafts = ResumeDraft::query()->where('owner_id', $request->user()->getKey())->get(['resume_id', 'locale', 'deleted_at', 'trash_reclaimed_at']);

        return Inertia::render('ResumeIndex', ['resumes' => $resumes->map(fn ($r) => ['id' => (string) Uuid::fromBytes($r->id), 'title' => $r->title,
            'locales' => $drafts->where('resume_id', $r->id)->whereNull('deleted_at')->pluck('locale')->values(),
            'retainedLocales' => $drafts->where('resume_id', $r->id)->whereNotNull('deleted_at')->whereNull('trash_reclaimed_at')->pluck('locale')->values(),
            'reclaimedLocales' => $drafts->where('resume_id', $r->id)->whereNotNull('trash_reclaimed_at')->pluck('locale')->values()]), 'source' => $this->source($request)]);
    }

    public function trash(Request $request, ResumeDrafts $drafts)
    {
        $trash = $drafts->trash($request->user(), SessionContext::fromRequest($request));

        return $request->expectsJson() ? response()->json(['trash' => $trash]) : Inertia::render('ResumeTrash', ['trash' => $trash]);
    }

    public function changeTrash(Request $request, ResumeDrafts $drafts, string $id, string $locale)
    {
        $this->only($request, ['expectedVersion', 'trashed', 'confirmed']);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'trashed' => ['required', 'boolean'], 'confirmed' => ['required', 'accepted']]);

        return $this->command($request, function () use ($request, $drafts, $id, $locale, $data) {
            $result = $drafts->changeTrash($request->user(), SessionContext::fromRequest($request), $id, $locale, (int) $data['expectedVersion'], (bool) $data['trashed']);

            return $request->expectsJson() ? response()->json(['draft' => $result]) : redirect('/workspace/resumes/trash')->with('status', $result['trashed'] ? 'Draft moved to trash. Recover it within 30 days.' : 'Private draft recovered.');
        });
    }

    private function source(Request $request): array
    {
        $profile = Profile::query()->where('owner_id', $request->user()->getKey())->firstOrFail();

        return ['version' => (int) $profile->version, 'entries' => $profile->content_json['entries']];
    }

    private function payload(Resume $resume, ResumeDraft $draft): array
    {
        return ['resumeId' => (string) Uuid::fromBytes($resume->id), 'title' => $resume->title, 'locale' => $draft->locale,
            'version' => (int) $draft->version, 'entries' => $draft->content_json['entries'], 'presentation' => $draft->content_json['presentation'] ?? ['template' => 'formal', 'sections' => []], 'selectedArtifactIds' => app(ResumeMedia::class)->selected($draft), 'selectedYoutubeIds' => app(PrivateYoutube::class)->selected($draft)];
    }

    public function show(Request $request, ResumeDrafts $drafts, string $id, string $locale)
    {
        $resume = $drafts->owned($request->user(), $id);
        $draft = $drafts->draft($resume, $locale);
        $payload = $this->payload($resume, $draft);
        $files = Artifact::query()->where('owner_id', $request->user()->id)->where('state', 'usable')
            ->where(fn ($query) => $query->whereNull('locale')->orWhere('locale', $locale))->orderByDesc('id')->simplePaginate(20, ['*'], 'mediaPage');
        $selected = Artifact::query()->where('owner_id', $request->user()->id)->whereIn('id', array_map(fn ($value) => Uuid::fromString($value)->getBytes(), $payload['selectedArtifactIds']))->get();

        $youtube = YoutubeLink::query()->where('owner_id', $request->user()->id)->where('state', 'saved')->where(fn ($query) => $query->whereNull('locale')->orWhere('locale', $locale))->orderByDesc('id')->get();

        $renditions = GeneratedDraftPdf::query()->where('owner_id', $request->user()->id)->where('draft_id', $draft->id)->orderByDesc('id')->limit(100)->get()->map->publicData();

        $uploadedCandidates = Artifact::query()->where('owner_id', $request->user()->id)->where('state', 'usable')->where('locale', $locale)->where('detected_mime', 'application/pdf')
            ->whereNotIn('reservation_id', DB::table('generated_draft_pdfs')->select('reservation_id'))
            ->whereNotIn('reservation_id', DB::table('generated_publication_pdfs')->select('reservation_id'))->orderByDesc('id')->simplePaginate(20, ['*'], 'pdfPage');

        return Inertia::render('ResumeEditor', ['draft' => $payload, 'canTrash' => $drafts->canTrash($draft), 'pdfDownloads' => app(PdfDownloadSettings::class)->summary($draft), 'renditions' => $renditions, 'uploadedPdf' => app(UploadedDraftPdfs::class)->summary($draft),
            'pdfLibrary' => ['items' => $uploadedCandidates->getCollection()->map->publicData(), 'previous' => $uploadedCandidates->previousPageUrl(), 'next' => $uploadedCandidates->nextPageUrl()],
            'youtubeLinks' => $youtube->map->publicData(), 'media' => ['items' => $files->getCollection()->map->publicData(),
                'selected' => $selected->map->publicData(), 'previous' => $files->previousPageUrl(), 'next' => $files->nextPageUrl()]]);
    }

    public function preview(Request $request, ResumeDrafts $drafts, string $id, string $locale)
    {
        $resume = $drafts->owned($request->user(), $id);
        $draft = $drafts->draft($resume, $locale);
        $source = $this->source($request);
        $current = array_column($draft->content_json['entries'], 'text', 'id');
        $incoming = array_column($source['entries'], 'text', 'id');
        $baseline = $draft->content_json['sourceEntries'];
        $ids = array_values(array_unique(array_merge(array_keys($current), array_keys($incoming))));

        return Inertia::render('ResumeSource', ['draft' => $this->payload($resume, $draft), 'sourceVersion' => $source['version'],
            'changes' => array_map(fn ($entryId) => ['id' => $entryId, 'draftText' => $current[$entryId] ?? null, 'sourceText' => $incoming[$entryId] ?? null,
                'protectedOverride' => array_key_exists($entryId, $current) && (! array_key_exists($entryId, $baseline) || $baseline[$entryId] !== $current[$entryId])], $ids)]);
    }

    private function validateSelection(Request $request, bool $title = false): array
    {
        $rules = ['locale' => ['required', 'in:en,de'], 'expectedSourceVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'selectedEntryIds' => ['present', 'array', 'list', 'max:100'], 'selectedEntryIds.*' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/']];
        if ($title) {
            $rules['title'] = ['required', 'string', 'max:120'];
        }
        $this->only($request, array_keys(array_filter($rules, fn ($k) => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY)));

        return $request->validate($rules);
    }

    private function only(Request $request, array $keys): void
    {
        abort_unless(array_diff(array_keys($request->except('_token', '_method')), $keys) === [], 422);
    }

    private function command(Request $request, callable $action)
    {
        try {
            return $action();
        } catch (HttpException $e) {
            if (! in_array($e->getStatusCode(), [409, 422], true) || $request->expectsJson()) {
                throw $e;
            }

            return back()->withErrors(['draft' => $e->getMessage() ?: 'The requested change was not saved. Reload the saved state and review your selection.']);
        }
    }

    public function store(Request $request, ResumeDrafts $drafts)
    {
        $data = $this->validateSelection($request, true);

        return $this->command($request, function () use ($request, $data, $drafts) {
            $id = $drafts->create($request->user(), $data['title'], $data['locale'], (int) $data['expectedSourceVersion'], $data['selectedEntryIds'], SessionContext::fromRequest($request));

            return redirect('/resumes/'.$id.'/drafts/'.$data['locale'])->with('status', 'Your private draft was created.');
        });
    }

    public function variant(Request $request, ResumeDrafts $drafts, string $id)
    {
        $drafts->owned($request->user(), $id);
        $data = $this->validateSelection($request);

        return $this->command($request, function () use ($request, $data, $drafts, $id) {
            $drafts->create($request->user(), '', $data['locale'], (int) $data['expectedSourceVersion'], $data['selectedEntryIds'], SessionContext::fromRequest($request), $id);

            return redirect('/resumes/'.$id.'/drafts/'.$data['locale'])->with('status', 'Your language draft was created.');
        });
    }

    public function update(Request $request, ResumeDrafts $drafts, string $id, string $locale)
    {
        $drafts->draft($drafts->owned($request->user(), $id), $locale);
        $this->only($request, ['expectedVersion', 'entries', 'selectedArtifactIds', 'selectedYoutubeIds', 'presentation']);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'entries' => ['present', 'array', 'list', 'max:100'], 'entries.*' => ['required', 'array:id,text'],
            'entries.*.id' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/'], 'entries.*.text' => ['required', 'string', 'max:2000'],
            'selectedArtifactIds' => ['sometimes', 'present', 'array', 'list', 'max:20'], 'selectedArtifactIds.*' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/'],
            'selectedYoutubeIds' => ['sometimes', 'present', 'array', 'list', 'max:20'], 'selectedYoutubeIds.*' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/'],
            'presentation' => ['sometimes', 'required', 'array:template,sections'],
            'presentation.template' => ['required_with:presentation', 'in:formal,sidebar,portfolio'],
            'presentation.sections' => ['present_with:presentation', 'array', 'list', 'max:100'],
            'presentation.sections.*' => ['required', 'array:entryId,heading,kind,artifactIds,youtubeIds'],
            'presentation.sections.*.entryId' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/'],
            'presentation.sections.*.heading' => ['present', 'nullable', 'string', 'max:120'],
            'presentation.sections.*.kind' => ['required', 'in:summary,experience,education,skills,languages,projects,certificates,interests,custom'],
            'presentation.sections.*.artifactIds' => ['present', 'array', 'list', 'max:20'], 'presentation.sections.*.artifactIds.*' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/'],
            'presentation.sections.*.youtubeIds' => ['present', 'array', 'list', 'max:20'], 'presentation.sections.*.youtubeIds.*' => ['required', 'uuid', 'regex:/\A[0-9a-f-]{36}\z/']]);

        return $this->command($request, function () use ($request, $drafts, $id, $locale, $data) {
            $drafts->save($request->user(), $id, $locale, (int) $data['expectedVersion'], $data['entries'], SessionContext::fromRequest($request), $data['selectedArtifactIds'] ?? null, $data['selectedYoutubeIds'] ?? null, $data['presentation'] ?? null);

            return redirect('/resumes/'.$id.'/drafts/'.$locale)->with('status', 'Your private draft was saved.');
        });
    }

    public function apply(Request $request, ResumeDrafts $drafts, string $id, string $locale)
    {
        $drafts->draft($drafts->owned($request->user(), $id), $locale);
        $this->only($request, ['expectedVersion', 'expectedSourceVersion', 'selectedEntryIds']);
        $data = $request->validate(['expectedVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'], 'expectedSourceVersion' => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'selectedEntryIds' => ['required', 'array', 'list', 'min:1', 'max:100'], 'selectedEntryIds.*' => ['required', 'uuid', 'distinct:strict', 'regex:/\A[0-9a-f-]{36}\z/']]);

        return $this->command($request, function () use ($request, $drafts, $id, $locale, $data) {
            $drafts->apply($request->user(), $id, $locale, (int) $data['expectedVersion'], (int) $data['expectedSourceVersion'], $data['selectedEntryIds'], SessionContext::fromRequest($request));

            return redirect('/resumes/'.$id.'/drafts/'.$locale)->with('status', 'Only your selected source entries were applied to this private draft.');
        });
    }
}
