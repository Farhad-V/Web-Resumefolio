<?php

namespace App\Api;

class ApiJsonPage
{
    private const MAX_BYTES = 8388608;

    public static function response(array $items, bool $hasMore, callable $cursorAfter)
    {
        $prefix = '{"data":[';
        $suffix = '],"nextCursor":';
        $encodedItems = [];
        $dataBytes = 0;
        foreach (array_values($items) as $index => $item) {
            $encoded = json_encode($item, JSON_THROW_ON_ERROR);
            $separator = $index === 0 ? '' : ',';
            if (strlen($prefix) + $dataBytes + strlen($separator) + strlen($encoded) + strlen($suffix) + 5 > self::MAX_BYTES) {
                break;
            }
            $encodedItems[] = $encoded;
            $dataBytes += strlen($separator) + strlen($encoded);
        }
        $values = array_values($items);
        $cursor = 'null';
        while ($encodedItems !== []) {
            $count = count($encodedItems);
            $cursor = json_encode($hasMore || $count < count($items) ? $cursorAfter($values[$count - 1]) : null, JSON_THROW_ON_ERROR);
            if (strlen($prefix) + $dataBytes + strlen($suffix) + strlen($cursor) + 1 <= self::MAX_BYTES) {
                break;
            }
            $dataBytes -= strlen(array_pop($encodedItems)) + ($count > 1 ? 1 : 0);
        }
        if ($encodedItems === [] && ($items !== [] || $hasMore)) {
            throw new ApiProblem(422, 'representation_too_large');
        }

        return response($prefix.implode(',', $encodedItems).$suffix.$cursor.'}', 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
