<?php

namespace App\Http\Controllers;

use App\Auth\SessionContext;
use App\Services\PrivateMedia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;

class PrivateMediaController extends Controller
{
    public function draftContent(Request $request, PrivateMedia $media, string $id, string $locale, string $artifactId)
    {
        return $this->content($request, $media, $artifactId, $id, $locale);
    }

    public function show(Request $request, PrivateMedia $media, string $artifactId)
    {
        $result = $media->resolve($request->user(), SessionContext::fromRequest($request), $artifactId, false);

        return response()->json(['artifact' => $result['artifact']->publicData()]);
    }

    public function content(Request $request, PrivateMedia $media, string $artifactId, ?string $id = null, ?string $locale = null)
    {
        $result = $media->resolve($request->user(), SessionContext::fromRequest($request), $artifactId, true, $id, $locale);
        $artifact = $result['artifact'];
        $body = $result['body'];
        $size = strlen($body);
        $etag = '"'.bin2hex($artifact->sha256).'"';
        $fallback = preg_replace('/[^\x20-\x7e]|[%\\\\\/]/', '_', $artifact->name);
        $headers = ['Content-Type' => $artifact->detected_mime === 'text/plain' ? 'text/plain; charset=UTF-8' : $artifact->detected_mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($artifact->detected_mime === 'application/pdf' || $request->query('download') === '1' ? 'attachment' : 'inline', $artifact->name, $fallback),
            'Content-Length' => (string) $size, 'Accept-Ranges' => 'bytes', 'ETag' => $etag, 'Content-Security-Policy' => "default-src 'none'; sandbox"];
        if ($request->isMethod('HEAD')) {
            return response('', 200, $headers);
        }
        $range = $request->header('Range', '');
        if ($request->hasHeader('If-Range') && $request->header('If-Range') !== $etag) {
            $range = '';
        }
        // A bounded single range; malformed/unsupported multipart ranges are ignored.
        if (strlen($range) <= 1024 && preg_match('/\Abytes=([0-9]*)-([0-9]*)\z/', $range, $matches) && ($matches[1] !== '' || $matches[2] !== '')) {
            // Saturate large decimal values without overflowing integer conversion.
            $number = static fn (string $value): int => strlen(ltrim($value, '0')) >= strlen((string) PHP_INT_MAX) ? PHP_INT_MAX : (int) $value;
            $start = $matches[1] === '' ? max(0, $size - $number($matches[2])) : $number($matches[1]);
            $end = $matches[1] === '' || $matches[2] === '' ? $size - 1 : $number($matches[2]);
            if ($matches[1] === '' && $number($matches[2]) === 0 || $start >= $size) {
                return response('', 416, [...$headers, 'Content-Length' => '0', 'Content-Range' => 'bytes */'.$size]);
            }
            if ($end >= $start) {
                $end = min($end, $size - 1);

                return response(substr($body, $start, $end - $start + 1), 206, [...$headers, 'Content-Length' => (string) ($end - $start + 1), 'Content-Range' => 'bytes '.$start.'-'.$end.'/'.$size]);
            }
        }

        return response($body, 200, $headers);
    }
}
