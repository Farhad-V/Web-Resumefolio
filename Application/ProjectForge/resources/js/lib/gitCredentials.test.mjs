import test from 'node:test';
import assert from 'node:assert/strict';
import { CredentialRequestError, displayedStatus, issueCredential, listCredentials, revokeCredential } from './gitCredentials.ts';

const actor = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const different = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const oldId = '11111111-1111-7111-8111-111111111111';
const newId = '22222222-2222-7222-8222-222222222222';
const secret = 'a'.repeat(64); // Synthetic opaque format only.
const createdAt = new Date(Date.now() - 86400_000).toISOString();
const expiresAt = new Date(Date.now() + 86400_000).toISOString();
const old = { id: oldId, access: 'read', createdAt, expiresAt, revokedAt: null, status: 'issued' };
const newest = { ...old, id: newId, access: 'write' };
const page = (data = [old], nextCursor = null, actorId = actor) => ({ actorId, data, nextCursor });
const response = (body, status = 200, headers = {}) => new Response(JSON.stringify(body), {
    status, headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store', ...headers },
});
const issued = { data: { id: newId, token: secret, expiresAt } };
const denied = error => error instanceof CredentialRequestError && error.kind === 'denied';
const uncertain = error => error instanceof CredentialRequestError && error.kind === 'unconfirmed';

function transportSequence(...steps) {
    const calls = [];
    const transport = async (url, opts) => {
        calls.push({ url, opts });
        const step = steps.shift();
        assert.ok(step !== undefined, 'unexpected automatic retry or extra request');
        if (step instanceof Error) throw step;
        return step;
    };
    return { calls, transport };
}

test('metadata GET uses safe transport and actor-bound exact response', async () => {
    const { calls, transport } = transportSequence(response(page()));
    assert.deepEqual(await listCredentials(actor, null, undefined, transport), page());
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/identity/git-credentials');
    const { opts } = calls[0];
    assert.equal(opts.method, 'GET');
    assert.equal(opts.body, undefined);
    assert.equal(opts.credentials, 'same-origin');
    assert.equal(opts.mode, 'same-origin');
    assert.equal(opts.redirect, 'error');
    assert.equal(opts.cache, 'no-store');
    assert.equal(opts.referrerPolicy, 'no-referrer');
});

test('metadata rejects wrong actor, unknown fields/status, duplicate/out-of-order rows and invalid cursor', async () => {
    const invalid = [
        page([old], null, different),
        { ...page(), token: secret },
        page([{ ...old, token: secret }]),
        page([{ ...old, status: 'usable' }]),
        page([{ ...old, revokedAt: createdAt }]),
        page([{ ...old, expiresAt: old.createdAt }]),
        page([old, old]),
        page([old, newest]), // Must be descending UUID.
        page([old], old.id), // Cursor only valid on full 25-row page.
    ];
    for (const body of invalid) {
        await assert.rejects(listCredentials(actor, null, undefined, async () => response(body)), uncertain);
    }
    await assert.rejects(listCredentials(actor, oldId, undefined, async () => response(page([newest]))), uncertain);
});

test('metadata rejects non-JSON, oversized bodies, bad cache policy, and denials', async () => {
    const invalid = [
        response(page(), 200, { 'Cache-Control': 'private' }),
        new Response('<html>session</html>', { status: 200, headers: { 'Content-Type': 'text/html', 'Cache-Control': 'no-store' } }),
        response(page(), 200, { 'Content-Length': '32769' }),
        new Response(' '.repeat(32769), { status: 200, headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' } }),
        response(page(), 201),
    ];
    for (const value of invalid) await assert.rejects(listCredentials(actor, null, undefined, async () => value), uncertain);
    for (const status of [401, 403, 404, 419]) {
        await assert.rejects(listCredentials(actor, null, undefined, async () => response({}, status)), denied);
    }
});

test('valid issuance requires correct actor before and matching issued metadata afterward', async () => {
    const { calls, transport } = transportSequence(response(page()), response(issued, 201), response(page([newest, old])));
    const result = await issueCredential(actor, 'write', 'synthetic', undefined, transport);
    assert.equal(result.id, newId);
    assert.equal(result.token === secret, true);
    assert.deepEqual(result.page, page([newest, old]));
    assert.deepEqual(calls.map(call => call.opts.method), ['GET', 'POST', 'GET']);
    assert.equal(calls[1].opts.headers['X-XSRF-TOKEN'], 'synthetic');
    assert.deepEqual(JSON.parse(calls[1].opts.body), { access: 'write' });
    assert.ok(calls.every(call => !call.url.includes(secret) && !(call.opts.body || '').includes(secret)));
});

test('issuance never retries unknown outcomes, never reveals unconfirmed credential', async () => {
    for (const third of [
        response(page([newest], null, different)),
        response(page([old])),
        response(page([{ ...newest, access: 'read' }])),
        response(page([{ ...newest, status: 'revoked', revokedAt: createdAt }])),
        response(page([{ ...newest, expiresAt: new Date(Date.now() + 100_000).toISOString() }])),
    ]) {
        const { calls, transport } = transportSequence(response(page()), response(issued, 201), third);
        await assert.rejects(issueCredential(actor, 'write', 'csrf', undefined, transport), uncertain);
        assert.equal(calls.filter(call => call.opts.method === 'POST').length, 1);
    }
    const { calls, transport } = transportSequence(response(page()), new Error('Synthetic response lost'));
    await assert.rejects(issueCredential(actor, 'read', 'csrf', undefined, transport), uncertain);
    assert.deepEqual(calls.map(call => call.opts.method), ['GET', 'POST']);
});

test('preflight identity or CSRF denial blocks mutations before any POST', async () => {
    let calls = 0;
    await assert.rejects(issueCredential(actor, 'write', 'bad csrf', undefined, async () => {
        calls++; return response(page());
    }), denied);
    assert.equal(calls, 0);
    const preflight = transportSequence(response(page([old], null, different)));
    await assert.rejects(issueCredential(actor, 'write', 'csrf', undefined, preflight.transport), uncertain);
    assert.deepEqual(preflight.calls.map(call => call.opts.method), ['GET']);
});

test('revocation verifies exact page and target before one body-free DELETE', async () => {
    const { calls, transport } = transportSequence(response(page()), new Response(null, { status: 204, headers: { 'Cache-Control': 'no-store' } }));
    await revokeCredential(actor, old, null, 'csrf', undefined, transport);
    assert.deepEqual(calls.map(call => call.opts.method), ['GET', 'DELETE']);
    assert.equal(calls[1].url, '/identity/git-credentials/' + oldId);
    assert.equal(calls[1].opts.body, undefined);
    assert.equal(calls[1].opts.headers['X-XSRF-TOKEN'], 'csrf');
});

test('empty no-content stream is compatible but injected nonempty bytes or declared content are rejected', async () => {
    // Chromium can expose an empty ReadableStream rather than null for HTTP
    // 204. Node's Response constructor prohibits a body for 204, so override
    // the body accessor only on this synthetic test response.
    const emptyResponse = (chunks, extra = {}) => {
        const value = new Response(null, { status: 204, headers: { 'Cache-Control': 'no-store', ...extra } });
        Object.defineProperty(value, 'body', { value: new ReadableStream({
            start(controller) {
                for (const chunk of chunks) controller.enqueue(new Uint8Array(chunk));
                controller.close();
            },
        }) });
        return value;
    };
    const accepted = transportSequence(response(page()), emptyResponse([]));
    await revokeCredential(actor, old, null, 'csrf', undefined, accepted.transport);
    assert.deepEqual(accepted.calls.map(call => call.opts.method), ['GET', 'DELETE']);
    for (const invalid of [emptyResponse([[1]]), emptyResponse([], { 'Content-Length': '1' })]) {
        const { calls, transport } = transportSequence(response(page()), invalid);
        await assert.rejects(revokeCredential(actor, old, null, 'csrf', undefined, transport), uncertain);
        assert.equal(calls.length, 2);
    }
});

test('stale or expired target blocks revocation; failed response is never replayed', async () => {
    for (const row of [
        newest,
        { ...old, status: 'revoked', revokedAt: createdAt },
        { ...old, expiresAt: new Date(Date.now() - 1000).toISOString() },
        { ...old, access: 'write' },
    ]) {
        const { calls, transport } = transportSequence(response(page([row])));
        await assert.rejects(revokeCredential(actor, old, null, 'csrf', undefined, transport), uncertain);
        assert.equal(calls.length, 1);
    }
    assert.equal(displayedStatus({ ...old, expiresAt: new Date(Date.now() - 1000).toISOString() }), 'expired');
    for (const failed of [
        new Error('Synthetic response lost'),
        new Response(null, { status: 204 }),
        response({}, 200),
    ]) {
        const { calls, transport } = transportSequence(response(page()), failed);
        await assert.rejects(revokeCredential(actor, old, null, 'csrf', undefined, transport), uncertain);
        assert.deepEqual(calls.map(call => call.opts.method), ['GET', 'DELETE']);
    }
    for (const status of [401, 403, 419]) {
        const { calls, transport } = transportSequence(response(page()), response({}, status));
        await assert.rejects(revokeCredential(actor, old, null, 'csrf', undefined, transport), denied);
        assert.equal(calls.length, 2);
    }
});
