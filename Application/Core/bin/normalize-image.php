<?php

// Fixed stdin/stdout codec worker. No Laravel bootstrap, credentials or user paths.
if (! extension_loaded('gd') || ! function_exists('imagewebp') || ! function_exists('exif_read_data')) {
    exit(3);
}

function tiffOrientation(string $tiff): int
{
    $little = substr($tiff, 0, 2) === 'II';
    if (strlen($tiff) < 8 || (! $little && substr($tiff, 0, 2) !== 'MM')) {
        return 1;
    }
    $short = static fn (int $offset) => $offset >= 0 && $offset + 2 <= strlen($tiff) ? unpack($little ? 'v' : 'n', substr($tiff, $offset, 2))[1] : null;
    $long = static fn (int $offset) => $offset >= 0 && $offset + 4 <= strlen($tiff) ? unpack($little ? 'V' : 'N', substr($tiff, $offset, 4))[1] : null;
    if ($short(2) !== 42) {
        return 1;
    }
    $offset = $long(4);
    $count = $offset === null ? null : $short($offset);
    if ($count === null || $count > intdiv(strlen($tiff) - $offset - 2, 12)) {
        return 1;
    }
    for ($index = 0; $index < $count; $index++) {
        $entry = $offset + 2 + 12 * $index;
        if ($short($entry) === 0x0112 && $short($entry + 2) === 3 && $long($entry + 4) === 1) {
            $orientation = $short($entry + 8);

            return in_array($orientation, range(1, 8), true) ? $orientation : 1;
        }
    }

    return 1;
}

function containerOrientation(string $body, int $type): int
{
    $png = $type === IMAGETYPE_PNG;
    $end = $png ? strlen($body) : min(strlen($body), 8 + unpack('V', substr($body, 4, 4))[1]);
    for ($offset = $png ? 8 : 12; $offset + ($png ? 12 : 8) <= $end;) {
        $length = unpack($png ? 'N' : 'V', substr($body, $offset + ($png ? 0 : 4), 4))[1];
        $overhead = $png ? 12 : 8;
        if ($length > $end - $offset - $overhead) {
            break;
        }
        $tag = substr($body, $offset + ($png ? 4 : 0), 4);
        if ($tag === ($png ? 'eXIf' : 'EXIF')) {
            $tiff = substr($body, $offset + 8, $length);

            return tiffOrientation(str_starts_with($tiff, "Exif\0\0") ? substr($tiff, 6) : $tiff);
        }
        if ($png && $tag === 'IEND') {
            break;
        }
        $offset += $length + $overhead + ($png ? 0 : ($length & 1));
    }

    return 1;
}

try {
    $body = stream_get_contents(STDIN, 10485761);
    if (! is_string($body) || strlen($body) < 1 || strlen($body) > 10485760) {
        throw new RuntimeException;
    }
    $info = @getimagesizefromstring($body);
    if (! is_array($info) || $info[0] < 1 || $info[1] < 1 || $info[0] > intdiv(12000000, $info[1]) || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new RuntimeException;
    }
    $orientation = 1;
    if ($info[2] === IMAGETYPE_JPEG) {
        $metadata = fopen('php://memory', 'w+b');
        fwrite($metadata, $body);
        rewind($metadata);
        $exif = @exif_read_data($metadata, 'IFD0', true);
        fclose($metadata);
        $orientation = (int) ($exif['IFD0']['Orientation'] ?? 1);
        unset($exif);
    } else {
        $orientation = containerOrientation($body, $info[2]);
    }
    $image = @imagecreatefromstring($body);
    unset($body);
    if (! $image instanceof GdImage) {
        throw new RuntimeException;
    }
    if (in_array($orientation, [2, 5, 7], true)) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 4) {
        imageflip($image, IMG_FLIP_VERTICAL);
    }
    $angle = match ($orientation) {
        3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0
    };
    if ($angle !== 0) {
        $rotated = imagerotate($image, $angle, 0);
        if (! $rotated instanceof GdImage) {
            throw new RuntimeException;
        }
        imagedestroy($image);
        $image = $rotated;
        unset($rotated);
    }
    imagealphablending($image, false);
    imagesavealpha($image, true);
    $ok = match ($info[2]) {
        IMAGETYPE_JPEG => imagejpeg($image, STDOUT, 90),
        IMAGETYPE_PNG => imagepng($image, STDOUT, 6),
        IMAGETYPE_WEBP => imagewebp($image, STDOUT, 85),
    };
    imagedestroy($image);
    if (! $ok) {
        throw new RuntimeException;
    }
} catch (Throwable) {
    fwrite(STDERR, "Image validation failed.\n");
    exit(2);
}
