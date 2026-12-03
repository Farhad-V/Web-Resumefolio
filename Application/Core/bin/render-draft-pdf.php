<?php

use Dompdf\Options;

// Dedicated bounded worker. It does not bootstrap Laravel or accept renderer options.
require dirname(__DIR__).'/vendor/autoload.php';

$html = stream_get_contents(STDIN, 1048577);
if (! is_string($html) || strlen($html) > 1048576) {
    exit(2);
}
$temporary = $argv[1] ?? '';
if (dirname($temporary) !== sys_get_temp_dir() || ! str_starts_with(basename($temporary), 'draft-pdf-') || ! is_dir($temporary) || is_link($temporary)) {
    exit(3);
}
try {
    $fonts = dirname(__DIR__).'/vendor/dompdf/dompdf/lib/fonts';
    $options = new Options;
    $options->setIsRemoteEnabled(false);
    $options->setIsPhpEnabled(false);
    $options->setIsJavascriptEnabled(false);
    $options->setAllowedProtocols(['file://']);
    $options->setChroot([$fonts]);
    $options->setTempDir($temporary);
    $options->setFontCache($temporary);
    $options->setDefaultFont('DejaVu Sans');
    $options->setIsFontSubsettingEnabled(true);
    $pdf = new Dompdf\Dompdf($options);
    $pdf->setPaper('A4');
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->render();
    if ($pdf->getCanvas()->get_page_count() > 30) {
        throw new RuntimeException('Draft PDF page limit exceeded.');
    }
    $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
    $pdf->getCanvas()->page_text(270, 810, '{PAGE_NUM} / {PAGE_COUNT}', $font, 8);
    echo $pdf->output();
} finally {
    foreach (glob($temporary.'/*') ?: [] as $file) {
        if (is_file($file) || is_link($file)) {
            unlink($file);
        }
    }
    rmdir($temporary);
}
