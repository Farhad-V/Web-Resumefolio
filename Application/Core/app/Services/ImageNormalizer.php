<?php

namespace App\Services;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class ImageNormalizer
{
    public static function inspect(string $body, ?string $name = null): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body);
        $info = @getimagesizefromstring($body);
        abort_unless(is_array($info) && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $info['mime'] === $mime, 422, 'The detected image format is unsupported or incomplete.');
        if ($name !== null) {
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            abort_unless(($mime === 'image/jpeg' && in_array($extension, ['jpg', 'jpeg'], true)) || ($mime === 'image/png' && $extension === 'png') || ($mime === 'image/webp' && $extension === 'webp'), 422, 'The file extension does not match the detected image format.');
        }
        abort_unless($info[0] > 0 && $info[1] > 0 && $info[0] <= intdiv(12000000, $info[1]), 422, 'Images must contain no more than 12 megapixels.');
        // Never silently flatten animation into its first frame.
        if ($mime === 'image/webp' && substr($body, 12, 4) === 'VP8X') {
            abort_if((ord($body[20]) & 2) !== 0, 422, 'Animated images are not supported.');
        }
        if ($mime === 'image/png') {
            for ($offset = 8; $offset + 12 <= strlen($body);) {
                $length = unpack('Nlength', substr($body, $offset, 4))['length'];
                abort_if(substr($body, $offset + 4, 4) === 'acTL', 422, 'Animated images are not supported.');
                if ($length > strlen($body) - $offset - 12) {
                    break;
                }
                $offset += $length + 12;
            }
        }

        return ['mime' => $mime, 'width' => $info[0], 'height' => $info[1]];
    }

    /** @param resource $input */
    public function normalize($input, string $expectedHash): array
    {
        $hash = hash_init('sha256');
        hash_update_stream($hash, $input);
        abort_unless(hash_equals($expectedHash, hash_final($hash, true)) && rewind($input), 409, 'The quarantined image changed.');
        $environment = array_fill_keys(array_keys(array_merge(getenv(), $_ENV, $_SERVER)), false);
        $environment['PATH'] = '/usr/local/bin:/usr/bin:/bin';
        $environment['LANG'] = 'C.UTF-8';
        $binary = config('image_admission.php_binary');
        abort_unless(is_string($binary) && str_starts_with($binary, '/') && is_executable($binary), 503, 'Image validation is unavailable.');
        $process = new Process([$binary, '-n', '-d', 'extension=gd', '-d', 'extension=exif', '-d', 'memory_limit=192M',
            '-d', 'allow_url_fopen=0', '-d', 'allow_url_include=0', '-d', 'open_basedir='.base_path('bin'),
            '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'error_reporting=0',
            '-d', 'disable_functions=exec,shell_exec,system,passthru,popen,proc_open,pcntl_exec,pcntl_fork,putenv,ini_set',
            base_path('bin/normalize-image.php')], base_path('bin'), $environment, $input, 15);
        $body = '';
        $errorBytes = 0;
        $tooLarge = false;
        $tooNoisy = false;
        // Keep only our bounded in-memory capture. Symfony's default output
        // buffers use php://temp and can otherwise spill private bytes to disk.
        $process->disableOutput();
        try {
            $process->start(function ($type, $chunk) use (&$body, &$errorBytes, &$tooLarge, &$tooNoisy) {
                if ($type === Process::OUT) {
                    if ($tooLarge || strlen($body) + strlen($chunk) > config('storage_admission.file_bytes.image')) {
                        $tooLarge = true;
                    } else {
                        $body .= $chunk;
                    }
                } else {
                    $errorBytes += strlen($chunk);
                    $tooNoisy = $errorBytes > 8192;
                }
            });
            // Callbacks must not throw: status/stop also drain pipes and would
            // otherwise re-enter a throwing callback before killing the child.
            while ($process->isRunning()) {
                $process->checkTimeout();
                abort_if($tooLarge, 422, 'The normalized image exceeds the selected image limit.');
                abort_if($tooNoisy, 503, 'Image validation is unavailable.');
                usleep(10000);
            }
            abort_if($tooLarge, 422, 'The normalized image exceeds the selected image limit.');
            abort_if($tooNoisy || $process->getExitCode() === 3, 503, 'Image validation is unavailable.');
            abort_unless($process->isSuccessful() && $body !== '', 422, 'The image could not be decoded and re-encoded.');

            return ['body' => $body, ...self::inspect($body)];
        } catch (ProcessTimedOutException) {
            abort(503, 'Image validation could not finish.');
        } finally {
            if ($process->isRunning()) {
                $process->stop(0, 9);
            }
        }
    }
}
