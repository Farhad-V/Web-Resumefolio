<?php

namespace Tests\Support;

class PdfFixture
{
    public static function exactSize(int $bytes): string
    {
        $padding = $bytes - strlen(self::body());
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $body = self::body(padding: $padding);
            $difference = $bytes - strlen($body);
            if ($difference === 0) {
                return $body;
            }
            unset($body);
            $padding += $difference;
        }
        throw new \RuntimeException('Synthetic PDF size could not be fixed.');
    }

    public static function transform(string $body, array $flags): string
    {
        $input = tmpfile();
        fwrite($input, $body);
        rewind($input);
        $process = proc_open(['/usr/bin/qpdf', ...$flags, '/proc/self/fd/0', '-'], [0 => $input, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        try {
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0 || ! is_string($output)) {
                throw new \RuntimeException('Synthetic PDF fixture generation failed: '.$error);
            }

            return $output;
        } finally {
            fclose($input);
        }
    }

    public static function body(string $catalog = '', array $extra = [], int $padding = 0): string
    {
        $content = "BT /F1 12 Tf 72 720 Td (Synthetic private PDF fixture) Tj ET\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R '.$catalog.' >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            ...$extra,
        ];
        $body = "%PDF-1.7\n%\xe2\xe3\xcf\xd3\n";
        if ($padding > 0) {
            $body .= '%'.str_repeat(' ', $padding)."\n";
        }
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($body);
            $body .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($body);
        $body .= 'xref'."\n0 ".count($offsets)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $body .= sprintf("%010d 00000 n \n", $offset);
        }

        return $body.'trailer << /Size '.count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
