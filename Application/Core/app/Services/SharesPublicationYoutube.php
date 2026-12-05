<?php

namespace App\Services;

use App\Models\PublicationRevision;
use App\Models\YoutubeLink;
use App\Support\DomainUuid;
use Illuminate\Support\Facades\DB;

trait SharesPublicationYoutube
{
    private function selectedYoutube(PublicationRevision $publication, string $id): ?array
    {
        $link = YoutubeLink::query()->whereKey(DomainUuid::bytes($id))->where('owner_id', $publication->owner_id)->where('state', 'saved')->first();
        if (! $link || ! preg_match('/\A[A-Za-z0-9_-]{11}\z/', $link->video_id)
            || ($link->locale !== null && $link->locale !== $publication->locale)
            || ! DB::table('publication_youtube_links')->where('publication_id', $publication->id)->where('owner_id', $publication->owner_id)->where('link_id', $link->id)->exists()) {
            return null;
        }
        $url = 'https://www.youtube.com/watch?v='.$link->video_id;
        foreach ($publication->snapshot_json['youtube'] as $selected) {
            if ($selected['id'] === $id && $selected['version'] === (int) $link->version && $selected['name'] === $link->name && $selected['url'] === $url) {
                return ['name' => $link->name, 'url' => $url, 'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$link->video_id.'?autoplay=0&rel=0'];
            }
        }

        return null;
    }

    private function sharedYoutube(PublicationRevision $publication, object $share): array
    {
        $items = [];
        foreach ($publication->snapshot_json['youtube'] as $selected) {
            $available = $this->selectedYoutube($publication, $selected['id']) !== null;
            $items[] = ['name' => $selected['name'], 'state' => $available ? 'available' : 'unavailable',
                // Reset local load consent across share/generation changes, without exposing share IDs.
                'key' => hash_hmac('sha256', bin2hex($share->id).':'.$share->generation.':'.$selected['id'], config('app.key')),
                'playerUrl' => $available ? '/shared/youtube/'.$selected['id'].'/player' : null,
                'watchUrl' => $available ? '/shared/youtube/'.$selected['id'].'/watch' : null];
        }

        return $items;
    }

    public function youtube(array $proof, string $id): array
    {
        return $this->withViewer($proof, function ($row, $publication) use ($id) {
            abort_unless($row->youtube_enabled, 404);
            $link = $this->selectedYoutube($publication, $id);
            abort_unless($link !== null, 404);

            return $link;
        });
    }
}
