<?php

namespace App\Services;

use App\Auth\SessionContext;
use App\Models\ResumeDraft;
use App\Models\User;
use App\Models\YoutubeLink;
use App\Support\DomainUuid;
use App\Support\IdentityAudit;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class PrivateYoutube
{
    public static function videoId(string $url): string
    {
        abort_if(strlen($url) > 2048 || preg_match('/[^\x21-\x7e]|[%\\\\]/', $url), 422, 'Use a complete HTTPS YouTube video link.');
        $parts = parse_url($url);
        abort_unless(is_array($parts) && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port']) && ! isset($parts['fragment']), 422, 'Use a complete HTTPS YouTube video link.');
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $query = [];
        foreach (explode('&', $parts['query'] ?? '') as $item) {
            if ($item === '') {
                continue;
            }
            $pair = explode('=', $item, 2);
            abort_unless(count($pair) === 2 && ! array_key_exists($pair[0], $query) && in_array($pair[0], ['v', 'si', 'feature', 't', 'start'], true)
                && preg_match('/\A[A-Za-z0-9_.-]{1,128}\z/', $pair[1]), 422, 'Use a single video link without playlist or custom player options.');
            $query[$pair[0]] = $pair[1];
        }
        $id = null;
        if ($host === 'youtu.be' && ! isset($query['v'])) {
            $id = substr($path, 1);
            abort_unless(str_starts_with($path, '/'), 422);
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($path === '/watch') {
                $id = $query['v'] ?? null;
            } elseif (! isset($query['v']) && preg_match('~\A/(?:shorts|embed)/([A-Za-z0-9_-]{11})\z~', $path, $matches)) {
                $id = $matches[1];
            }
        }
        abort_unless(is_string($id) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $id), 422, 'Choose a supported YouTube watch, short or share URL.');

        return $id;
    }

    private function actor(User $user, SessionContext $context): User
    {
        $actor = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        abort_unless($context->admitted($actor), 403);

        return $actor;
    }

    public function save(User $user, SessionContext $context, string $url, string $name, ?string $locale): array
    {
        $video = self::videoId($url);

        return DB::transaction(function () use ($user, $context, $video, $name, $locale) {
            $actor = $this->actor($user, $context);
            $existing = YoutubeLink::query()->where('owner_id', $actor->id)->where('video_id', $video)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->state === 'saved' && $existing->name === $name && $existing->locale === $locale, 409, 'This video has different saved details or was removed. Check your library.');

                return ['link' => $existing->publicData(), 'created' => false];
            }
            abort_if(YoutubeLink::query()->where('owner_id', $actor->id)->count() >= 100, 422, 'Your library supports up to 100 saved YouTube identities, including removed links.');
            $link = new YoutubeLink;
            $link->forceFill(['id' => Uuid::uuid7()->getBytes(), 'owner_id' => $actor->id, 'video_id' => $video, 'name' => $name, 'locale' => $locale, 'state' => 'saved', 'version' => 1])->save();
            IdentityAudit::record('media.youtube_saved', $actor, null, ['link_id' => (string) Uuid::fromBytes($link->id)]);

            return ['link' => $link->publicData(), 'created' => true];
        });
    }

    public function resolve(User $user, SessionContext $context, string $id, ?string $resume = null, ?string $locale = null): array
    {
        return DB::transaction(function () use ($user, $context, $id, $resume, $locale) {
            $actor = $this->actor($user, $context);
            if ($resume !== null) {
                $drafts = app(ResumeDrafts::class);
                $draft = $drafts->draft($drafts->owned($actor, $resume, true), (string) $locale, true);
                abort_unless(DB::table('resume_youtube_links')->where('draft_id', $draft->id)->where('owner_id', $actor->id)->where('link_id', DomainUuid::bytes($id))->exists(), 404);
            }
            $link = YoutubeLink::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $actor->id)->where('state', 'saved')->lockForUpdate()->firstOrFail();

            return $link->publicData();
        });
    }

    public function retire(User $user, SessionContext $context, string $id, int $version): array
    {
        return DB::transaction(function () use ($user, $context, $id, $version) {
            $actor = $this->actor($user, $context);
            $link = YoutubeLink::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($version === (int) $link->version || ($link->state === 'retired' && $version === (int) $link->version - 1), 409, 'The saved link changed. Reload your library.');
            abort_if(DB::table('resume_youtube_links')->where('link_id', $link->id)->exists(), 409, 'This link is selected in a draft. Remove its draft selections first.');
            abort_if(DB::table('publication_youtube_links')->where('link_id', $link->id)->exists(), 409, 'This link is retained by a published version.');
            if ($link->state !== 'retired') {
                $link->forceFill(['state' => 'retired', 'version' => $version + 1])->save();
                IdentityAudit::record('media.youtube_retired', $actor, null, ['link_id' => $id]);
            }

            return $link->publicData();
        });
    }

    public function selected(ResumeDraft $draft): array
    {
        return DB::table('resume_youtube_links')->where('draft_id', $draft->id)->where('owner_id', $draft->owner_id)->orderBy('position')->pluck('link_id')->map(fn ($id) => (string) Uuid::fromBytes($id))->all();
    }

    public function replace(User $actor, ResumeDraft $draft, array $ids): void
    {
        abort_unless(count($ids) <= 20 && count(array_unique($ids)) === count($ids), 422);
        $binary = array_map(fn ($id) => DomainUuid::bytes($id), $ids);
        $links = YoutubeLink::query()->where('owner_id', $actor->id)->whereIn('id', $binary)->orderBy('id')->lockForUpdate()->get();
        abort_unless($links->count() === count($ids), 422, 'Select links from your own library.');
        foreach ($links as $link) {
            abort_unless($link->state === 'saved' && ($link->locale === null || $link->locale === $draft->locale), 422, 'Select saved links matching the draft language.');
        }
        DB::table('resume_youtube_links')->where('draft_id', $draft->id)->where('owner_id', $actor->id)->delete();
        foreach ($binary as $position => $id) {
            DB::table('resume_youtube_links')->insert(['draft_id' => $draft->id, 'owner_id' => $actor->id, 'link_id' => $id, 'position' => $position, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
