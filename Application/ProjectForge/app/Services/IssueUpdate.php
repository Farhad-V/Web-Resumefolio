<?php

namespace App\Services;

use App\Api\ApiProblem;
use App\Api\IssueInput;
use App\Models\IdentityActor;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class IssueUpdate
{
    protected function recordEvent(array $event): void
    {
        DB::table('issue_events')->insert($event);
    }

    public function update(IdentityActor $actor, string $repository, string $issue, array $input, string $key): array
    {
        abort_unless(preg_match('/\A[\x21-\x7e]{1,128}\z/', $key), 422);
        $repositoryBytes = Uuid::fromString($repository)->getBytes();
        $issueBytes = Uuid::fromString($issue)->getBytes();
        $operation = 'PATCH /api/v1/repositories/'.$repository.'/issues/'.$issue;

        return DB::transaction(function () use ($actor, $repository, $repositoryBytes, $issue, $issueBytes, $operation, $input, $key) {
            $current = IdentityActor::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($current && $current->active && $current->issuer === $actor->issuer
                && $current->core_subject === $actor->core_subject, 404);
            $repo = DB::table('repositories')->where('id', $repositoryBytes)->lockForUpdate()->first();
            $grant = DB::table('repository_grants')->where('repository_id', $repositoryBytes)
                ->where('user_id', $actor->id)->lockForUpdate()->first();
            abort_unless($repo && $repo->state === 'active' && $grant
                && in_array($grant->role, ['reader', 'writer', 'owner'], true), 404);
            abort_unless(in_array($grant->role, ['writer', 'owner'], true), 403);
            $row = DB::table('issues')->where('id', $issueBytes)->where('repository_id', $repositoryBytes)->lockForUpdate()->first();
            abort_unless($row !== null, 404);
            $outcome = DB::table('idempotency_records')->where('actor_id', $actor->id)
                ->where('operation', $operation)->where('key_hash', hash('sha256', $key, true))
                ->lockForUpdate()->first();
            if ($outcome && $outcome->state === 'completed' && $outcome->expires_at <= now()->format('Y-m-d H:i:s')) {
                DB::table('idempotency_records')->where('id', $outcome->id)->delete();
                $outcome = null;
            }
            if ($outcome) {
                if (! hash_equals($outcome->payload_hash, $input['hash'])) {
                    throw new ApiProblem(409, 'idempotency_conflict');
                }
                if ($outcome->state !== 'completed') {
                    throw new ApiProblem(409, 'operation_pending');
                }
                abort_unless($outcome->response_status === 200 && is_string($outcome->response_json), 503);

                return ['status' => 200, 'body' => $outcome->response_json];
            }
            if ((int) $row->version !== $input['expectedVersion'] || $row->version >= 9007199254740991) {
                throw new ApiProblem(409, 'version_conflict');
            }
            $values = app(IssueInput::class)->merge([
                'title' => $row->title, 'body' => $row->body, 'state' => $row->state,
                'priority' => $row->priority,
                'assigneeId' => $row->assignee_id === null ? null : (string) Uuid::fromBytes($row->assignee_id),
                'dueDate' => $row->due_date, 'dueTimezone' => $row->due_timezone,
            ], $input['changes']);
            $assigneeBytes = $values['assigneeId'] === null ? null : Uuid::fromString($values['assigneeId'])->getBytes();
            if ($assigneeBytes !== null) {
                abort_unless(DB::table('repository_grants as g')->join('identity_actors as a', 'a.id', '=', 'g.user_id')
                    ->where('g.repository_id', $repositoryBytes)->where('g.user_id', $assigneeBytes)
                    ->whereIn('g.role', ['reader', 'writer', 'owner'])->where('a.active', true)
                    ->where('a.issuer', $actor->issuer)->lockForUpdate()->exists(), 422);
            }
            $version = (int) $row->version + 1;
            $now = now();
            DB::table('issues')->where('id', $issueBytes)->update([
                'title' => $values['title'], 'body' => $values['body'], 'state' => $values['state'],
                'priority' => $values['priority'], 'assignee_id' => $assigneeBytes,
                'due_date' => $values['dueDate'], 'due_timezone' => $values['dueTimezone'],
                'version' => $version, 'updated_at' => $now,
            ]);
            $this->recordEvent(['id' => Uuid::uuid7()->getBytes(), 'issue_id' => $issueBytes,
                'repository_id' => $repositoryBytes, 'actor_id' => $actor->id, 'version' => $version,
                'event_type' => $row->state !== $values['state'] ? 'moved' : 'updated', 'created_at' => $now]);
            $body = json_encode(['data' => [
                'id' => $issue, 'repositoryId' => $repository, 'number' => (int) $row->issue_no,
                'title' => $values['title'], 'body' => $values['body'], 'state' => $values['state'],
                'priority' => $values['priority'], 'assigneeId' => $values['assigneeId'],
                'dueDate' => $values['dueDate'], 'dueTimezone' => $values['dueTimezone'], 'version' => $version,
            ]], JSON_THROW_ON_ERROR);
            $recordId = Uuid::uuid7()->getBytes();
            $completed = now();
            DB::table('idempotency_records')->insert([
                'id' => $recordId, 'actor_id' => $actor->id, 'operation' => $operation,
                'key_hash' => hash('sha256', $key, true), 'payload_hash' => $input['hash'],
                'state' => 'completed', 'resource_id' => $issueBytes, 'response_status' => 200,
                'response_json' => $body, 'created_at' => $now,
                'completed_at' => $completed, 'expires_at' => $completed->copy()->addDays(7),
            ]);

            return ['status' => 200, 'body' => DB::table('idempotency_records')->where('id', $recordId)->value('response_json')];
        }, 3);
    }
}
