<?php

namespace Tests\Feature;

use App\Api\ApiJsonPage;
use App\Api\ApiProblem;
use Tests\TestCase;

class ApiJsonPageTest extends TestCase
{
    public function test_full_serialized_envelope_can_use_exactly_eight_mib(): void
    {
        $overhead = strlen('{"data":[{"text":""}],"nextCursor":null}');
        $response = ApiJsonPage::response([['text' => str_repeat('x', 8388608 - $overhead)]], false, fn () => 'unused');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(8388608, strlen($response->getContent()));
        $this->assertStringEndsWith('"}],"nextCursor":null}', $response->getContent());
    }

    public function test_escaped_bytes_reduce_a_page_without_skipping_the_first_omitted_item(): void
    {
        $first = ['id' => 1, 'text' => str_repeat('é', 900000)];
        $second = ['id' => 2, 'text' => str_repeat('é', 900000)];
        $response = ApiJsonPage::response([$first, $second], false, fn ($item) => 'after-'.$item['id']);
        $page = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([1], array_column($page['data'], 'id'));
        $this->assertSame('after-1', $page['nextCursor']);
        $this->assertLessThanOrEqual(8388608, strlen($response->getContent()));
        $page = json_decode(ApiJsonPage::response([$second], false, fn () => 'unused')->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([2], array_column($page['data'], 'id'));
        $this->assertNull($page['nextCursor']);
    }

    public function test_a_single_oversized_projection_fails_without_partial_success(): void
    {
        try {
            ApiJsonPage::response([['text' => str_repeat('é', 1400000)]], false, fn () => 'unused');
            $this->fail('A single oversized representation cannot produce success.');
        } catch (ApiProblem $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertSame('representation_too_large', $e->apiCode);
        }
    }

    public function test_an_exhausted_page_does_not_reserve_an_unnecessary_cursor(): void
    {
        $overhead = strlen('{"data":[{"text":""},{}],"nextCursor":null}');
        $response = ApiJsonPage::response([['text' => str_repeat('x', 8388608 - $overhead)], (object) []], false, fn () => str_repeat('c', 2048));
        $this->assertSame(8388608, strlen($response->getContent()));
        $this->assertStringEndsWith(',{}],"nextCursor":null}', $response->getContent());
    }
}
