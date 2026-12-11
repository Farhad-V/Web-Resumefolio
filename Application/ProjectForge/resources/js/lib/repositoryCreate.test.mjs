import test from 'node:test';
import assert from 'node:assert/strict';
import { createRepository, repositoryStatus } from './repositoryCreate.ts';
const id = '11111111-1111-4111-8111-111111111111';
const attempt = Object.freeze({ key: 'repository-request-0001', name: 'Private project' });
const response = (data, status = 202) => new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } });

test('a lost response retains the same key and payload on explicit retry', async () => {
    const requests = [];
    const transport = async (url, options) => {
        requests.push({ url, options });
        if (requests.length === 1) throw new Error('Response lost after possible commit');
        return response({ data: { id, state: 'provisioning' } });
    };
    const first = await createRepository(attempt, 'csrf', undefined, transport);
    assert.equal(first.kind, 'error'); assert.equal(first.editable, false); assert.equal(first.retryable, true);
    const second = await createRepository(attempt, 'csrf', undefined, transport);
    assert.equal(second.kind, 'accepted'); assert.equal(second.repository.id, id);
    assert.equal(requests.length, 2);
    assert.equal(requests[0].options.body, requests[1].options.body);
    assert.equal(requests[0].options.headers['Idempotency-Key'], requests[1].options.headers['Idempotency-Key']);
    assert.equal(requests[0].options.credentials, 'same-origin');
    assert.equal(requests[0].options.redirect, 'error');
    assert.equal(requests[0].options.headers['X-XSRF-TOKEN'], 'csrf');
    assert.deepEqual(JSON.parse(requests[0].options.body), { displayName: attempt.name });
});

test('malformed, HTML and oversized confirmations preserve uncertainty', async () => {
    for (const result of [response({ data: { id: 'wrong', state: 'active' } }),
        new Response('<html>login</html>', { status: 202 }),
        response({ data: { id, state: 'provisioning', extra: 'unexpected' } }),
        new Response(' '.repeat(8193), { status: 202, headers: { 'Content-Type': 'application/json' } })]) {
        const outcome = await createRepository(attempt, '', undefined, async () => result);
        assert.equal(outcome.kind, 'error'); assert.equal(outcome.editable, false); assert.equal(outcome.retryable, true);
    }
});

test('validation permits editing; access denial and conflicts do not silently replace request identity', async () => {
    for (const status of [400, 413, 415, 422, 401, 403, 419, 409, 429, 503]) {
        const outcome = await createRepository(attempt, '', undefined, async () => new Response('', { status }));
        assert.equal(outcome.kind, 'error');
        assert.equal(outcome.editable, [400, 413, 415, 422].includes(status));
        assert.equal(outcome.retryable, [429, 503].includes(status));
    }
});

test('status is body-free and rejects another repository identity', async () => {
    let options;
    const result = await repositoryStatus(id, undefined, async (url, input) => {
        options = input; assert.equal(url, `/workspace/repositories/${id}/provisioning`);
        return response({ data: { id, displayName: 'Private project', state: 'provisioning' } }, 200);
    });
    assert.equal(result.state, 'provisioning'); assert.equal(options.body, undefined);
    await assert.rejects(repositoryStatus(id, undefined, async () => response({ data: {
        id: '22222222-2222-4222-8222-222222222222', displayName: 'Other', state: 'active',
    } }, 200)));
});