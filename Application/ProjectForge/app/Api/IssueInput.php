<?php

namespace App\Api;

use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;
use Throwable;

class IssueInput
{
    private function object(Request $request): array
    {
        abort_unless($request->query() === [], 422);
        abort_unless(strtolower(trim(explode(';', $request->header('Content-Type', ''))[0])) === 'application/json', 415);
        $raw = $request->getContent();
        abort_if(strlen($raw) > 1048576, 413);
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

    public function values(array $input): array
    {
        abort_unless(array_diff(array_keys($input), ['title', 'body', 'priority', 'assigneeId', 'dueDate', 'dueTimezone']) === []
            && isset($input['title'], $input['body']) && is_string($input['title']) && is_string($input['body']), 422);
        $title = preg_replace('/\A\s+|\s+\z/u', '', $input['title']);
        abort_unless(is_string($title) && mb_strlen($title) >= 1 && mb_strlen($title) <= 255 && mb_strlen($input['body']) <= 65535, 422);
        $priority = array_key_exists('priority', $input) ? $input['priority'] : 'normal';
        abort_unless(in_array($priority, ['low', 'normal', 'high'], true), 422);
        $assignee = $input['assigneeId'] ?? null;
        abort_unless($assignee === null || (is_string($assignee) && Uuid::isValid($assignee)
            && (string) Uuid::fromString($assignee) === $assignee), 422);
        $date = $input['dueDate'] ?? null;
        $zone = $input['dueTimezone'] ?? null;
        if ($date !== null || $zone !== null) {
            abort_unless(is_string($date) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date)
                && is_string($zone) && strlen($zone) <= 64 && in_array($zone, \DateTimeZone::listIdentifiers(), true), 422);
            $instant = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            abort_unless($instant && $instant->format('Y-m-d') === $date && substr($date, 0, 4) >= '1000', 422);
        }
        $values = ['title' => $title, 'body' => $input['body'], 'priority' => $priority,
            'assigneeId' => $assignee, 'dueDate' => $date, 'dueTimezone' => $zone];

        return $values;
    }

    public function create(Request $request): array
    {
        $input = $this->object($request);
        $values = $this->values($input);
        $present = array_keys($input);
        sort($present, SORT_STRING);

        return ['values' => $values, 'hash' => hash('sha256', json_encode(
            ['values' => $values, 'present' => $present], JSON_THROW_ON_ERROR
        ), true)];
    }

    public function update(Request $request): array
    {
        $input = $this->object($request);
        abort_unless(array_diff(array_keys($input), ['expectedVersion', 'title', 'body', 'state', 'priority', 'assigneeId', 'dueDate', 'dueTimezone']) === []
            && isset($input['expectedVersion']) && is_int($input['expectedVersion'])
            && $input['expectedVersion'] >= 1 && $input['expectedVersion'] <= 9007199254740991
            && count($input) >= 2, 422);
        $common = array_intersect_key($input, array_fill_keys(['title', 'body', 'priority', 'assigneeId'], true));
        $normalized = $this->values($common + ['title' => 'Validation placeholder', 'body' => '']);
        foreach (array_keys($common) as $key) {
            $input[$key] = $normalized[$key];
        }
        if (array_key_exists('state', $input)) {
            abort_unless(in_array($input['state'], ['todo', 'in_progress', 'done'], true), 422);
        }
        if (array_key_exists('dueDate', $input) || array_key_exists('dueTimezone', $input)) {
            if (! array_key_exists('dueDate', $input)) {
                abort_unless($input['dueTimezone'] !== null, 422);
            }
            $date = array_key_exists('dueDate', $input) ? $input['dueDate'] : '2000-01-01';
            $this->values(['title' => 'Validation placeholder', 'body' => '',
                'dueDate' => $date, 'dueTimezone' => $input['dueTimezone'] ?? null]);
        }
        ksort($input, SORT_STRING);
        $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR), true);
        $version = $input['expectedVersion'];
        unset($input['expectedVersion']);

        return ['changes' => $input, 'expectedVersion' => $version, 'hash' => $hash];
    }

    public function merge(array $current, array $changes): array
    {
        $next = array_replace($current, $changes);
        if (array_key_exists('dueDate', $changes) && $changes['dueDate'] === null) {
            $next['dueDate'] = null;
            $next['dueTimezone'] = null;
        } elseif (! array_key_exists('dueDate', $changes) && array_key_exists('dueTimezone', $changes)) {
            abort_unless($current['dueDate'] !== null, 422);
        }
        $state = $next['state'];
        unset($next['state']);

        return [...$this->values($next), 'state' => $state];
    }
}
