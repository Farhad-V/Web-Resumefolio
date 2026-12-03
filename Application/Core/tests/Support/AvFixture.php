<?php

namespace Tests\Support;

class AvFixture
{
    public static function mp3(): string
    {
        return self::encode('mp3');
    }

    public static function encode(string $extension, bool $unsupported = false, bool $withAudio = false): string
    {
        $path = tempnam(sys_get_temp_dir(), 'av-fixture-');
        $arguments = ['-f', 'lavfi', '-i', $extension === 'mp3' ? 'anullsrc=r=44100:cl=stereo' : 'color=c=blue:s=64x64:r=10'];
        if ($withAudio) {
            array_push($arguments, '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo', '-c:a', $extension === 'mp4' ? 'aac' : 'libopus');
        }
        array_push($arguments, ...($extension === 'mp3' ? ['-c:a', 'libmp3lame', '-f', 'mp3']
            : ['-c:v', $extension === 'mp4' ? ($unsupported ? 'mpeg4' : 'libx264') : 'libvpx-vp9', '-pix_fmt', 'yuv420p', '-f', $extension]));
        try {
            $process = proc_open(['/usr/bin/ffmpeg', '-v', 'error', '-nostdin', '-y', ...$arguments, '-t', '0.3', '-threads', '1', $path],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0) {
                throw new \RuntimeException('Synthetic media encoding failed: '.$error);
            }

            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }
}
