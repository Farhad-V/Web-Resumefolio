<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

class YoutubeLink extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    public function publicData(): array
    {
        abort_unless(preg_match('/\A[A-Za-z0-9_-]{11}\z/', $this->video_id) === 1, 409, 'This link is unavailable.');

        return ['id' => (string) Uuid::fromBytes($this->id), 'name' => $this->name, 'locale' => $this->locale, 'version' => (int) $this->version,
            'state' => $this->state, 'url' => 'https://www.youtube.com/watch?v='.$this->video_id,
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$this->video_id.'?autoplay=0&rel=0'];
    }
}
