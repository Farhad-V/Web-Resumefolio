<?php

namespace Tests\Feature;

use App\Api\ApiProblem;
use App\Services\RepositoryReadProjection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RepositoryReferenceProjectionTest extends TestCase
{
    private const REPOSITORY = '11111111-1111-4111-8111-111111111138';

    private function validate(array $data, mixed $position = null): array
    {
        return (new RepositoryReadProjection)->validate(
            ['data' => $data, 'position' => $position],
            self::REPOSITORY,
            [
                'operation' => 'refs',
                'revision' => '',
                'path' => '',
                'limit' => 100,
            ]
        );
    }

    private static function fixture(): array
    {
        return [
            'repositoryId' => self::REPOSITORY,
            'defaultBranch' => 'develop',
            'defaultRevision' => str_repeat('a', 40),
            'branches' => [
                [
                    'name' => 'develop',
                    'revision' => str_repeat('a', 40),
                ],
                [
                    'name' => 'main',
                    'revision' => str_repeat('b', 40),
                ],
            ],
            'tags' => [
                [
                    'name' => 'v1.0.0',
                    'objectId' => str_repeat('c', 40),
                    'revision' => str_repeat('a', 40),
                ],
            ],
        ];
    }

    public function test_valid_references_are_preserved(): void
    {
        $data = self::fixture();

        self::assertSame(
            ['data' => $data, 'position' => null],
            $this->validate($data)
        );
    }

    public function test_empty_repository_is_supported(): void
    {
        $data = [
            'repositoryId' => self::REPOSITORY,
            'defaultBranch' => 'main',
            'defaultRevision' => null,
            'branches' => [],
            'tags' => [],
        ];

        self::assertSame($data, $this->validate($data)['data']);
    }

    public function test_detached_head_is_supported(): void
    {
        $data = self::fixture();
        $data['defaultBranch'] = null;

        self::assertSame($data, $this->validate($data)['data']);
    }

    public function test_sha256_references_are_supported(): void
    {
        $data = self::fixture();
        $data['defaultRevision'] = str_repeat('a', 64);
        $data['branches'][0]['revision'] = str_repeat('a', 64);
        $data['branches'][1]['revision'] = str_repeat('b', 64);
        $data['tags'][0]['objectId'] = str_repeat('c', 64);
        $data['tags'][0]['revision'] = str_repeat('a', 64);

        self::assertSame($data, $this->validate($data)['data']);
    }

    public static function invalidReferences(): array
    {
        $base = self::fixture();

        $wrongRepository = $base;
        $wrongRepository['repositoryId'] = 'another-repository';

        $wrongDefault = $base;
        $wrongDefault['defaultRevision'] = str_repeat('d', 40);

        $mixedFormats = $base;
        $mixedFormats['branches'][1]['revision'] = str_repeat('b', 64);

        $duplicateBranch = $base;
        $duplicateBranch['branches'][] = $base['branches'][0];

        $duplicateTag = $base;
        $duplicateTag['tags'][] = $base['tags'][0];

        $invalidName = $base;
        $invalidName['branches'][1]['name'] = "invalid\nbranch";

        $invalidHash = $base;
        $invalidHash['tags'][0]['revision'] = 'HEAD';

        $unexpectedField = $base;
        $unexpectedField['storagePath'] = '/private/repository';

        $excessiveReferences = $base;
        for ($i = 0; $i < 100; $i++) {
            $excessiveReferences['branches'][] = [
                'name' => 'branch-'.$i,
                'revision' => str_repeat('a', 40),
            ];
        }

        return [
            'wrong repository' => [$wrongRepository],
            'wrong default revision' => [$wrongDefault],
            'mixed object formats' => [$mixedFormats],
            'duplicate branch' => [$duplicateBranch],
            'duplicate tag' => [$duplicateTag],
            'invalid name' => [$invalidName],
            'invalid hash' => [$invalidHash],
            'unexpected field' => [$unexpectedField],
            'reference limit exceeded' => [$excessiveReferences],
        ];
    }

    #[DataProvider('invalidReferences')]
    public function test_invalid_references_are_rejected(array $data): void
    {
        $this->expectException(ApiProblem::class);

        $this->validate($data);
    }

    public function test_reference_cursor_is_rejected(): void
    {
        $this->expectException(ApiProblem::class);

        $this->validate(self::fixture(), ['after' => 'main']);
    }
}
