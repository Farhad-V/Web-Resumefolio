<?php

namespace App\Services;

use App\Api\ApiProblem;
use App\Models\IdentityActor;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class IssueCreate
{
    protected function recordEvent(array $event): void
    {
        DB::table('issue_events')->insert($event);
    }

    public function create(IdentityActor $actor, string $repository, array $input, string $key): array
    {
        abort_unless(preg_match('/\A[\x21-\x7e]{1,128}\z/', $key), 422);
        $repositoryBytes = Uuid::fromString($repository)->getBytes();
        $operation = 'POST /api/v1/repositories/'.$repository.'/issues';

        return DB::transaction(function () use ($actor, $repository, $repositoryBytes, $operation, $input, $key) {
            $current = IdentityActor::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($current && $current->active && $current->issuer === $actor->issuer
                && $current->core_subject === $actor->core_subject, 404);
            $repo = DB::table('repositories')->where('id', $repositoryBytes)->lockForUpdate()->first();
            $grant = DB::table('repository_grants')->where('repository_id', $repositoryBytes)
                ->where('user_id', $actor->id)->lockForUpdate()->first();
            abort_unless($repo && $repo->state === 'active' && $grant
                && in_array($grant->role, ['reader', 'writer', 'owner'], true), 404);
            abort_unless(in_array($grant->role, ['writer', 'owner'], true), 403);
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
                abort_unless($outcome->response_status === 201 && is_string($outcome->response_json), 503);

                return ['status' => 201, 'body' => $outcome->response_json];
            }
            $values = $input['values'];
            $assigneeBytes = $values['assigneeId'] === null ? null : Uuid::fromString($values['assigneeId'])->getBytes();
            if ($assigneeBytes !== null) {
                $eligible = DB::table('repository_grants as g')->join('identity_actors as a', 'a.id', '=', 'g.user_id')
                    ->where('g.repository_id', $repositoryBytes)->where('g.user_id', $assigneeBytes)
                    ->whereIn('g.role', ['reader', 'writer', 'owner'])->where('a.active', true)
                    ->where('a.issuer', $actor->issuer)->lockForUpdate()->exists();
                abort_unless($eligible, 422);
            }
            abort_if($repo->next_issue_no >= 9007199254740991, 409);
            $id = Uuid::uuid7();
            $number = (int) $repo->next_issue_no;
            $now = now();
            DB::table('repositories')->where('id', $repositoryBytes)->update(['next_issue_no' => $number + 1]);
            DB::table('issues')->insert([
                'id' => $id->getBytes(), 'repository_id' => $repositoryBytes, 'issue_no' => $number,
                'title' => $values['title'], 'body' => $values['body'], 'state' => 'todo',
                'priority' => $values['priority'], 'assignee_id' => $assigneeBytes,
                'due_date' => $values['dueDate'], 'due_timezone' => $values['dueTimezone'],
                'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->recordEvent(['id' => Uuid::uuid7()->getBytes(), 'issue_id' => $id->getBytes(),
                'repository_id' => $repositoryBytes, 'actor_id' => $actor->id,
                'version' => 1, 'event_type' => 'created', 'created_at' => $now]);
            $body = json_encode(['data' => [
                'id' => (string) $id, 'repositoryId' => $repository, 'number' => $number,
                'title' => $values['title'], 'body' => $values['body'], 'state' => 'todo',
                'priority' => $values['priority'], 'assigneeId' => $values['assigneeId'],
                'dueDate' => $values['dueDate'], 'dueTimezone' => $values['dueTimezone'], 'version' => 1,
            ]], JSON_THROW_ON_ERROR);
            $recordId = Uuid::uuid7()->getBytes();
            $completed = now();
            DB::table('idempotency_records')->insert([
                'id' => $recordId, 'actor_id' => $actor->id, 'operation' => $operation,
                'key_hash' => hash('sha256', $key, true), 'payload_hash' => $input['hash'],
                'state' => 'completed', 'resource_id' => $id->getBytes(), 'response_status' => 201,
                'response_json' => $body, 'created_at' => $now,
                'completed_at' => $completed, 'expires_at' => $completed->copy()->addDays(7),
            ]);

            // Read the stored JSON representation for both initial and replayed
            // responses, avoiding a first/retry formatting difference in MySQL.
            return ['status' => 201, 'body' => DB::table('idempotency_records')->where('id', $recordId)->value('response_json')];
        }, 3);
    }
}
