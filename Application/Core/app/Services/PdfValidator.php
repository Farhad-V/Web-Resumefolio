<?php

namespace App\Services;

use JsonException;

class PdfValidator
{
    public static function header(string $body): void
    {
        abort_unless(preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $body) && preg_match('/%%EOF[\x20\t\r\n]*\z/', $body)
            && (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) === 'application/pdf', 422, 'Choose a complete PDF with a matching file type.');
    }

    /** @param resource $input */
    public function validate($input): void
    {
        $this->run($input, ['--suppress-recovery', '--check']);
        try {
            $document = json_decode($this->run($input, ['--suppress-recovery', '--json=2', '--json-key=qpdf', '--json-key=pages', '--json-key=encrypt', '--json-stream-data=none']), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(422, 'This PDF exceeds the supported structure complexity.');
        }
        abort_unless(is_array($document) && ($document['qpdf'][0]['jsonversion'] ?? null) === 2, 503, 'PDF validation is unavailable.');
        abort_unless(($document['encrypt']['encrypted'] ?? null) === false && is_array($document['pages'] ?? null) && count($document['pages']) > 0, 422, 'Encrypted or empty PDFs are not supported.');
        $denied = ['/OpenAction', '/AA', '/JS', '/JavaScript', '/Launch', '/EmbeddedFiles', '/EmbeddedFile', '/Filespec', '/EF', '/AF',
            '/RichMedia', '/RichMediaContent', '/RichMediaSettings', '/Movie', '/Sound', '/GoToR', '/GoToE', '/SubmitForm', '/ImportData',
            '/XFA', '/AcroForm', '/Collection', '/3D', '/3DD', '/3DA', '/Rendition', '/OPI'];
        $inspect = function ($node) use (&$inspect, $denied): void {
            if (is_string($node)) {
                abort_if(in_array($node, $denied, true), 422, 'Interactive actions, forms and embedded files are not supported in private PDFs.');
            } elseif (is_array($node)) {
                foreach ($node as $key => $value) {
                    abort_if(is_string($key) && in_array($key, $denied, true), 422, 'Interactive actions, forms and embedded files are not supported in private PDFs.');
                    $inspect($value);
                }
            }
        };
        $inspect($document['qpdf']);
    }

    /** @param resource $input */
    private function run($input, array $flags): string
    {
        $binary = config('pdf_admission.qpdf_binary');
        abort_unless(is_string($binary) && str_starts_with($binary, '/') && is_executable($binary) && is_executable('/usr/bin/prlimit') && rewind($input), 503, 'PDF validation is unavailable.');
        // FD 0 is the already opened, inode-bound regular file, not a pipe or user path.
        // qpdf needs seeking; /proc/self/fd/0 reopens that same held inode.
        $process = @proc_open(['/usr/bin/prlimit', '--as=268435456:268435456', '--cpu=10:10', '--fsize=0:0', '--core=0:0', '--nofile=32:32', '--',
            $binary, ...$flags, '/proc/self/fd/0'], [0 => $input, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, '/', ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8']);
        abort_unless(is_resource($process), 503, 'PDF validation is unavailable.');
        $body = '';
        $errorBytes = 0;
        $deadline = microtime(true) + 15;
        try {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            do {
                $chunk = stream_get_contents($pipes[1], 65536);
                if (is_string($chunk)) {
                    abort_if(strlen($body) + strlen($chunk) > 1048576, 422, 'This PDF exceeds the supported structure complexity.');
                    $body .= $chunk;
                }
                $errorBytes += strlen(stream_get_contents($pipes[2], 8193) ?: '');
                abort_if($errorBytes > 8192 || microtime(true) > $deadline, 503, 'PDF validation could not finish.');
                $status = proc_get_status($process);
                if (! $status['running'] && feof($pipes[1]) && feof($pipes[2])) {
                    break;
                }
                if ($status['running']) {
                    usleep(10000);
                }
            } while (true);
            abort_if($status['signaled'] || in_array($status['exitcode'], [126, 127], true), 503, 'PDF validation is unavailable.');
            abort_unless($status['exitcode'] === 0, 422, 'The PDF is invalid, encrypted or requires structural repair.');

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
