<?php

namespace App\Api;

use Illuminate\Http\Request;
use Throwable;

class StrictJsonObject
{
    public static function read(Request $request, int $maxBytes): array
    {
        abort_unless($request->query() === [], 422);
        abort_unless(strtolower(trim(explode(';', $request->header('Content-Type', ''))[0])) === 'application/json', 415);
        $raw = $request->getContent();
        abort_if(strlen($raw) > $maxBytes, 413);
        try {
            $object = json_decode($raw, false, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new ApiProblem(400, 'invalid_json');
        }
        abort_unless($object instanceof \stdClass, 422);
        // Inspect top-level key tokens, including escaped spellings, before using
        // json_decode's object projection, which otherwise discards duplicates.
        $depth = 0;
        $seen = [];
        for ($i = 0, $length = strlen($raw); $i < $length; $i++) {
            if ($raw[$i] === '"') {
                $start = $i;
                for ($i++; $i < $length; $i++) {
                    if ($raw[$i] === '\\') {
                        $i++;
                    } elseif ($raw[$i] === '"') {
                        break;
                    }
                }
                $next = $i + 1;
                while ($next < $length && str_contains(" \t\r\n", $raw[$next])) {
                    $next++;
                }
                if ($depth === 1 && ($raw[$next] ?? '') === ':') {
                    $key = json_decode(substr($raw, $start, $i - $start + 1), true, flags: JSON_THROW_ON_ERROR);
                    abort_if(isset($seen[$key]), 422);
                    $seen[$key] = true;
                }
            } elseif ($raw[$i] === '{' || $raw[$i] === '[') {
                $depth++;
            } elseif ($raw[$i] === '}' || $raw[$i] === ']') {
                $depth--;
            }
        }

        return get_object_vars($object);
    }
}
