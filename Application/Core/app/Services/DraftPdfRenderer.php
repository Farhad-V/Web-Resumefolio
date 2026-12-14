<?php

namespace App\Services;

class DraftPdfRenderer
{
    public const IDENTITY = 'dompdf-3.1.6/trusted-draft-v1';

    public static function fingerprint(array $inputs): string
    {
        // Rebuild key order: MySQL's JSON storage may reorder object properties.
        $canonical = ['title' => $inputs['title'], 'locale' => $inputs['locale'], 'version' => $inputs['version'],
            'entries' => array_map(fn ($entry) => ['id' => $entry['id'], 'text' => $entry['text']], $inputs['entries'])];
        if (isset($inputs['presentation'])) {
            $canonical['presentation'] = ResumePresentation::fingerprint($inputs['presentation']);
        }

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR), true);
    }

    public function render(array $inputs): string
    {
        $html = view('pdf.draft', ['snapshot' => $inputs])->render();

        return $this->renderHtml($html);
    }

    protected function renderHtml(string $html): string
    {
        abort_if(strlen($html) > 1048576, 422, 'This content exceeds the rendering input limit.');
        $input = tmpfile();
        abort_unless(is_resource($input), 503, 'PDF rendering is unavailable.');
        $process = null;
        $pipes = [];
        $temporary = null;
        try {
            $temporary = tempnam(sys_get_temp_dir(), 'draft-pdf-');
            abort_unless(is_string($temporary) && unlink($temporary) && mkdir($temporary, 0700), 503, 'PDF temporary storage is unavailable.');
            abort_unless(fwrite($input, $html) === strlen($html) && rewind($input) && is_executable('/usr/bin/prlimit'), 503);
            // Only a fixed worker receives escaped, trusted-template HTML. No app/DB secrets.
            $process = @proc_open(['/usr/bin/prlimit', '--as=536870912:536870912', '--cpu=10:10', '--fsize=33554432:33554432', '--core=0:0', '--nofile=64:64', '--',
                PHP_BINARY, '-d', 'memory_limit=128M', base_path('bin/render-draft-pdf.php'), $temporary],
                [0 => $input, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, '/', ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8']);
            abort_unless(is_resource($process), 503, 'PDF rendering is unavailable.');
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $body = '';
            $errors = 0;
            $deadline = microtime(true) + 15;
            do {
                $chunk = stream_get_contents($pipes[1], 65536);
                abort_if(strlen($body) + strlen($chunk ?: '') > config('storage_admission.file_bytes.pdf'), 422, 'The generated PDF exceeds its allowance.');
                $body .= $chunk ?: '';
                $errors += strlen(stream_get_contents($pipes[2], 8193) ?: '');
                abort_if($errors > 8192 || microtime(true) > $deadline, 503, 'PDF rendering did not finish within its limits.');
                $status = proc_get_status($process);
                if (! $status['running'] && feof($pipes[1]) && feof($pipes[2])) {
                    break;
                }
                usleep(10000);
            } while (true);
            abort_unless(! $status['signaled'] && $status['exitcode'] === 0, 503, 'PDF rendering failed. Earlier PDFs remain unchanged.');
            PdfValidator::header($body);

            return $body;
        } finally {
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process, 9);
                }
                foreach ($pipes as $pipe) {
                    fclose($pipe);
                }
                proc_close($process);
            }
            fclose($input);
            if (is_string($temporary) && is_dir($temporary)) {
                foreach (glob($temporary.'/*') ?: [] as $file) {
                    if (is_file($file) || is_link($file)) {
                        unlink($file);
                    }
                }
                rmdir($temporary);
            }
        }
    }
}
