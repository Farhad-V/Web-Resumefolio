<?php

namespace App\Http\Controllers;

use App\Api\ApiJsonPage;
use App\Api\ApiProblem;
use App\Identity\CoreIdentity;
use App\Models\IdentityActor;
use App\Repositories\VisibleRepositories;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

class IssueApiController
{
    private function after(mixed $cursor, string $context): int
    {
        try {
            if (! is_string($cursor) || ! preg_match('/\A[A-Za-z0-9_-]{1,2048}\z/', $cursor)) {
                throw new \RuntimeException;
            }
            $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
            if ($raw === false || rtrim(strtr(base64_encode($raw), '+/', '-_'), '=') !== $cursor) {
                throw new \RuntimeException;
            }
            json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            $data = json_decode(Crypt::decryptString(strtr($cursor, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data) || array_keys($data) !== ['context', 'after']
                || $data['context'] !== $context || ! is_int($data['after'])
                || $data['after'] < 1 || $data['after'] > 9007199254740991) {
                throw new \RuntimeException;
            }

            return $data['after'];
        } catch (Throwable) {
            throw new ApiProblem(422, 'invalid_cursor');
        }
    }

    private function cursor(string $context, int $after): string
    {
        $cursor = rtrim(strtr(Crypt::encryptString(json_encode(
            ['context' => $context, 'after' => $after], JSON_THROW_ON_ERROR
        )), '+/', '-_'), '=');
        if (strlen($cursor) > 2048) {
            throw new \RuntimeException('Issue cursor exceeds its bound.');
        }

        return $cursor;
    }

    public function index(Request $request, CoreIdentity $core, VisibleRepositories $repositories, string $repository)
    {
        $claims = $core->claims((string) $request->bearerToken(), 'issue:read');
        $actor = IdentityActor::query()->where('issuer', $claims->iss)
            ->where('core_subject', $claims->sub)->first();
        abort_unless($actor && $actor->active, 404);
        $core->status($claims);
        abort_unless(Uuid::isValid($repository) && (string) Uuid::fromString($repository) === $repository, 404);
        $bytes = Uuid::fromString($repository)->getBytes();
        abort_unless($repositories->query($actor)->where('r.id', $bytes)->exists(), 404);

        abort_unless($request->getContent() === ''
            && array_diff(array_keys($request->query()), ['state', 'limit', 'cursor']) === [], 422);
        $limit = $request->query('limit', '25');
        $state = $request->query('state');
        abort_unless(is_string($limit) && preg_match('/\A[1-9][0-9]{0,2}\z/', $limit)
            && (int) $limit <= 100, 422);
        abort_unless(! array_key_exists('state', $request->query())
            || in_array($state, ['todo', 'in_progress', 'done'], true), 422);
        $limit = (int) $limit;
        $context = hash('sha256', json_encode([
            'issue-list-v1', (string) Uuid::fromBytes($actor->id), $actor->issuer,
            $actor->core_subject, $repository, $state, $limit, 'issue-number-ascending',
        ], JSON_THROW_ON_ERROR));
        $after = array_key_exists('cursor', $request->query())
            ? $this->after($request->query('cursor'), $context) : 0;
        $query = DB::table('issues')->where('repository_id', $bytes)->where('issue_no', '>', $after);
        if ($state !== null) {
            $query->where('state', $state);
        }
        $rows = $query->orderBy('issue_no')->limit($limit + 1)->get();
        $items = $rows->take($limit)->map(fn ($row) => [
            'id' => (string) Uuid::fromBytes($row->id),
            'repositoryId' => $repository, 'number' => (int) $row->issue_no,
            'title' => $row->title, 'body' => $row->body,
            'state' => $row->state, 'priority' => $row->priority,
            'assigneeId' => $row->assignee_id === null ? null : (string) Uuid::fromBytes($row->assignee_id),
            'dueDate' => $row->due_date, 'dueTimezone' => $row->due_timezone,
            'version' => (int) $row->version,
        ])->all();

        return ApiJsonPage::response($items, $rows->count() > $limit,
            fn ($item) => $this->cursor($context, $item['number']));
    }
}
