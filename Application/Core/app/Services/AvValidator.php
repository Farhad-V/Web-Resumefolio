<?php

namespace App\Services;

use JsonException;

class AvValidator
{
    public static function header(string $header, string $name, string $category): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = match (true) {
            $category === 'audio' && $extension === 'mp3' && (str_starts_with($header, 'ID3') || (strlen($header) > 1 && ord($header[0]) === 255 && (ord($header[1]) & 224) === 224)) => 'audio/mpeg',
            $category === 'video' && $extension === 'mp4' && substr($header, 4, 4) === 'ftyp' && in_array(substr($header, 8, 4), ['isom', 'iso2', 'mp41', 'mp42', 'avc1'], true) => 'video/mp4',
            $category === 'video' && $extension === 'webm' && self::webmHeader($header) => 'video/webm',
            default => null,
        };
        abort_unless($mime !== null, 422, 'Choose an MP3, MP4 or WebM with matching bytes and upload category.');

        return $mime;
    }

    private static function webmHeader(string $header): bool
    {
        if (! str_starts_with($header, "\x1a\x45\xdf\xa3")) {
            return false;
        }
        $offset = 4;
        $read = static function (bool $identifier) use ($header, &$offset): ?int {
            if ($offset >= strlen($header)) {
                return null;
            }
            $first = ord($header[$offset++]);
            $mask = 128;
            $length = 1;
            while ($length <= 8 && ($first & $mask) === 0) {
                $length++;
                $mask >>= 1;
            }
            if ($length > ($identifier ? 4 : 8) || $offset + $length - 1 > strlen($header)) {
                return null;
            }
            $value = $identifier ? $first : $first & ($mask - 1);
            for ($index = 1; $index < $length; $index++) {
                $value = ($value << 8) | ord($header[$offset++]);
            }

            return $value;
        };
        $size = $read(false);
        if ($size === null || $size < 1 || $size > 4000 || $offset + $size > strlen($header)) {
            return false;
        }
        $end = $offset + $size;
        $type = null;
        while ($offset < $end) {
            $id = $read(true);
            $length = $read(false);
            if ($id === null || $length === null || $length < 0 || $offset + $length > $end) {
                return false;
            }
            if ($id === 0x4282) {
                if ($type !== null) {
                    return false;
                }
                $type = substr($header, $offset, $length);
            }
            $offset += $length;
        }

        return $type === 'webm';
    }

    /** @param resource $input */
    public function validate($input, string $name): void
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $demuxer = match ($extension) {
            'mp3' => 'mp3', 'mp4' => 'mov', 'webm' => 'matroska', default => ''
        };
        abort_unless($demuxer !== '', 422);
        $options = ['-v', 'error', '-threads', '1', '-protocol_whitelist', 'file', '-format_whitelist', $demuxer,
            '-probesize', '5242880', '-analyzeduration', '5000000', '-max_alloc', '67108864', '-f', $demuxer];
        if ($extension === 'mp4') {
            array_push($options, '-enable_drefs', '0', '-use_absolute_path', '0');
        }
        try {
            $data = json_decode($this->run($input, 'ffprobe', [...$options, '-show_entries', 'format=format_name,duration:stream=codec_name,codec_type,width,height,pix_fmt,avg_frame_rate,sample_rate,channels:stream_disposition=attached_pic', '-of', 'json', '/proc/self/fd/0']), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(422, 'Media structure is unsupported.');
        }
        $duration = (float) ($data['format']['duration'] ?? 0);
        abort_unless(is_finite($duration) && $duration > 0 && $duration <= ($extension === 'mp3' ? 1800 : 600), 422, 'Use audio up to 30 minutes or video up to 10 minutes.');
        $streams = $data['streams'] ?? [];
        abort_unless(is_array($streams) && count($streams) >= 1 && count($streams) <= ($extension === 'mp3' ? 1 : 2), 422, 'Only the supported audio and video tracks are accepted.');
        $types = [];
        $videoCount = 0;
        foreach ($streams as $stream) {
            $type = $stream['codec_type'] ?? '';
            abort_if(in_array($type, $types, true) || ($stream['disposition']['attached_pic'] ?? 0) !== 0, 422, 'Extra tracks and cover attachments are unsupported.');
            $types[] = $type;
            $codec = $stream['codec_name'] ?? '';
            if ($type === 'audio') {
                abort_unless(in_array($codec, $extension === 'mp3' ? ['mp3'] : ($extension === 'mp4' ? ['aac'] : ['opus', 'vorbis']), true)
                    && (int) ($stream['channels'] ?? 0) >= 1 && (int) $stream['channels'] <= 2
                    && (int) ($stream['sample_rate'] ?? 0) >= 8000 && (int) $stream['sample_rate'] <= 48000, 422, 'Use supported mono or stereo audio up to 48 kHz.');
            } elseif ($type === 'video' && $extension !== 'mp3') {
                $videoCount++;
                $rate = explode('/', $stream['avg_frame_rate'] ?? '0/1');
                $fps = (float) $rate[0] / max(1, (float) ($rate[1] ?? 1));
                abort_unless(in_array($codec, $extension === 'mp4' ? ['h264'] : ['vp8', 'vp9'], true) && ($stream['pix_fmt'] ?? '') === 'yuv420p'
                    && ($stream['width'] ?? 0) > 0 && $stream['width'] <= 1920 && ($stream['height'] ?? 0) > 0 && $stream['height'] <= 1080
                    && $fps > 0 && $fps <= 30, 422, 'Use supported 8-bit video up to 1920 × 1080 and 30 frames per second.');
            } else {
                abort(422, 'Subtitles, data and attachments are unsupported.');
            }
        }
        abort_unless($extension === 'mp3' || $videoCount === 1, 422, 'A video track is required.');
        // Full decode to the null muxer: no saved output, rewriting or transcoding.
        $progress = $this->run($input, 'ffmpeg', ['-nostdin', '-nostats', '-progress', 'pipe:1', '-xerror', '-err_detect', 'explode', ...$options, '-i', '/proc/self/fd/0', '-map', '0', '-threads', '1', '-f', 'null', '-']);
        preg_match_all('/^out_time_us=([0-9]+)$/m', $progress, $times);
        $end = (int) end($times[1]);
        abort_unless(str_contains($progress, 'progress=end') && $end > 0 && $end <= ($extension === 'mp3' ? 1800 : 600) * 1000000, 422, 'Decoded media exceeds its duration allowance.');
    }

    /** @param resource $input */
    private function run($input, string $tool, array $arguments): string
    {
        $binary = config('av_admission.'.$tool.'_binary');
        abort_unless(is_string($binary) && str_starts_with($binary, '/') && is_executable($binary) && is_executable('/usr/bin/prlimit') && rewind($input), 503, 'Media validation is unavailable.');
        $process = @proc_open(['/usr/bin/prlimit', '--as=1073741824:1073741824', '--cpu=45:45', '--fsize=0:0', '--core=0:0', '--nofile=32:32', '--', $binary, ...$arguments],
            [0 => $input, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, '/', ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8', 'OPENBLAS_NUM_THREADS' => '1']);
        abort_unless(is_resource($process), 503, 'Media validation is unavailable.');
        $body = '';
        $errors = 0;
        $deadline = microtime(true) + 60;
        try {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            do {
                $chunk = stream_get_contents($pipes[1], 65536) ?: '';
                abort_if(strlen($body) + strlen($chunk) > 262144, 422, 'Media structure exceeds the supported complexity.');
                $body .= $chunk;
                $errors += strlen(stream_get_contents($pipes[2], 8193) ?: '');
                abort_if($errors > 8192 || microtime(true) > $deadline, 422, 'Media validation exceeded its processing allowance.');
                $status = proc_get_status($process);
                if (! $status['running'] && feof($pipes[1]) && feof($pipes[2])) {
                    break;
                }
                usleep(10000);
            } while (true);
            abort_if(in_array($status['exitcode'], [126, 127], true), 503, 'Media validation is unavailable.');
            abort_unless(! $status['signaled'] && $status['exitcode'] === 0 && $errors === 0, 422, 'Media is damaged or outside the supported profile.');

            return $body;
        } finally {
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    }
}
