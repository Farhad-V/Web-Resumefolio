<?php

namespace App\Services;

use App\Api\ApiProblem;
use App\Api\ReadCursor;
use App\Models\IdentityActor;
use Illuminate\Http\Request;

class RepositoryContent
{
    public function read(
        Request $request,
        IdentityActor $actor,
        string $repository,
        string $operation,
        RepositoryReadClient $reader,
        ReadCursor $cursors
    ): string {
        if ($operation === 'refs') {
            abort_unless($request->getContent() === '' && $request->query() === [], 422);

            $result = $reader->read($actor, $repository, [
                'operation' => 'refs',
                'revision' => '',
                'path' => '',
                'limit' => 100,
            ], null);

            $body = json_encode([
                'data' => $result['data'],
                'nextCursor' => null,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

            if (strlen($body) > 8388608) {
                throw new ApiProblem(422, 'representation_too_large');
            }

            return $body;
        }

        abort_unless(in_array($operation, ['files', 'history'], true), 422);
        $allowed = $operation === 'files' ? ['revision', 'path', 'limit', 'cursor'] : ['revision', 'limit', 'cursor'];
        abort_unless($request->getContent() === '' && array_diff(array_keys($request->query()), $allowed) === [], 422);
        $revision = $request->query('revision');
        $limit = $request->query('limit', '25');
        $path = $operation === 'files' ? $request->query('path', '') : '';
        abort_unless(is_string($revision) && preg_match('/\A(?:[a-fA-F0-9]{40}|[a-fA-F0-9]{64})\z/', $revision), 422);
        abort_unless(is_string($limit) && preg_match('/\A[1-9][0-9]{0,2}\z/', $limit) && (int) $limit <= 100, 422);
        if (! RepositoryReadProjection::path($path)) {
            throw new ApiProblem(422, 'unsupported_path');
        }
        $parameters = ['operation' => $operation, 'revision' => strtolower($revision), 'path' => $path, 'limit' => (int) $limit];
        $context = $cursors->context($actor, $repository, $parameters);
        $position = array_key_exists('cursor', $request->query()) ? $cursors->load($request->query('cursor'), $actor, $context) : null;
        $result = $reader->read($actor, $repository, $parameters, $position);
        $cursor = $result['position'] === null ? null : $cursors->store($actor, $context, $result['position']);
        $body = json_encode(['data' => $result['data'], 'nextCursor' => $cursor], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > 8388608) {
            throw new ApiProblem(422, 'representation_too_large');
        }

        return $body;
    }
}
