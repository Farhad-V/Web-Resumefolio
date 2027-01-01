const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const forgeRoot = path.resolve(__dirname, '../../ProjectForge');
const fixture = '/tests/browser/git-credentials/';
const endpoint = '/identity/git-credentials';
const actor = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const otherActor = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const oldest = '11111111-1111-7111-8111-111111111111';
const expired = '22222222-2222-7222-8222-222222222222';
const existing = '33333333-3333-7333-8333-333333333333';
const issued = '44444444-4444-7444-8444-444444444444';
const uncertain = '55555555-5555-7555-8555-555555555555';
const malformedIssue = '66666666-6666-7666-8666-666666666666';
const mismatchedIssue = '77777777-7777-7777-8777-777777777777';
const reloadIssue = '88888888-8888-7888-8888-888888888888';
const syntheticSecret = 'a'.repeat(64); // Never accepted by any real authority.
const unknownSecret = 'b'.repeat(64);
const day = 86400_000;
const now = Date.now();
const iso = offset => new Date(now + offset * day).toISOString();
function credential(id, access, createdAt, expiresAt, revokedAt, status) {
    return { id, access, createdAt, expiresAt, revokedAt, status };
}

async function assertNoSecretPersistence(page, secret) {
    const leaked = await page.evaluate(value => {
        const storage = [
            JSON.stringify(Object.entries(localStorage)),
            JSON.stringify(Object.entries(sessionStorage)),
            JSON.stringify(history.state),
            location.href,
            document.cookie,
        ];
        return storage.some(part => part && part.includes(value));
    }, secret);
    assert.equal(leaked, false, 'synthetic secret must not appear in persistent browser state, URL, or cookies');
}
async function assertSecretNotRendered(page, secret) {
    assert.equal(await page.evaluate(value =>
        document.body.innerText.includes(value) ||
        [...document.querySelectorAll('input,textarea')].some(element => element.value.includes(value)), secret),
    false, 'secret must be removed from rendered controls and text');
}
async function assertNoOverflow(page, mode, width) {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), mode + ' overflow at ' + width);
}

(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [forgeRoot] })).href);
    const server = await createServer({
        root: forgeRoot,
        configFile: path.join(forgeRoot, 'tests/browser/issue-workspace/vite.config.mjs'),
        // Chromium route.fulfill(204) can expose a body stream even for an empty
        // mock; exercise actual HTTP null-body semantics through loopback-only
        // synthetic middleware registered before Vite's fallback.
        plugins: [{
            name: 'synthetic-credential-no-content',
            configureServer(vite) {
                vite.middlewares.use((request, response, next) => {
                    if (request.method !== 'DELETE' || !request.url.startsWith(endpoint + '/')) return next();
                    response.statusCode = 204;
                    response.setHeader('Cache-Control', 'no-store');
                    response.end();
                });
            },
        }],
        server: { host: '127.0.0.1', port: 0 },
    });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            const context = await browser.newContext({ viewport, colorScheme: 'dark', reducedMotion: 'reduce' });
            await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
            const page = await context.newPage();
            page.setDefaultTimeout(5000);
            const errors = [];
            const requests = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('request', request => {
                // Capture only a boolean; never collect or print request bodies.
                requests.push([request.url().includes(syntheticSecret), request.url().includes(unknownSecret),
                    (request.postData() || '').includes(syntheticSecret), (request.postData() || '').includes(unknownSecret)]);
            });
            let listMode = 'valid';
            let issueMode = 'valid';
            let revokeMode = 'valid';
            let gets = 0;
            let paged = 0;
            const submissions = [];
            const revocations = [];
            const records = [
                credential(existing, 'write', iso(-1), iso(89), null, 'issued'),
                credential(expired, 'read', iso(-100), iso(-10), null, 'expired'),
                ...Array.from({ length: 23 }, (_, index) => credential(
                    '1' + (0xff00000 - index).toString(16).padStart(7, '0') + '-0000-7000-8000-000000000000',
                    'read', iso(-101 - index / 2), iso(-11 - index / 2), null, 'expired')),
                credential(oldest, 'read', iso(-120), iso(-30), iso(-110), 'revoked'),
            ];
            await page.route('**/identity/git-credentials**', async route => {
                const request = route.request();
                const url = new URL(request.url());
                const json = (body, status = 200) => route.fulfill({
                    status, headers: { 'cache-control': 'no-store', 'referrer-policy': 'no-referrer' }, json: body,
                });
                if (request.method() === 'GET') {
                    gets++;
                    assert.equal(url.pathname, endpoint);
                    assert.equal(request.postData(), null);
                    if (listMode === 'denied') return json({}, 403);
                    if (listMode === 'session-expired') return json({}, 419);
                    const cursor = url.searchParams.get('cursor');
                    if (cursor) paged++;
                    const index = cursor ? records.findIndex(item => item.id === cursor) + 1 : 0;
                    assert.ok(!cursor || index > 0, 'cursor must identify last row');
                    const rows = records.slice(index, index + 25);
                    if (listMode === 'foreign') return json({ actorId: otherActor, data: rows, nextCursor: null });
                    if (listMode === 'malformed') return json({ actorId: actor, data: [{ ...rows[0], status: 'usable', token: unknownSecret }], nextCursor: null });
                    return json({ actorId: actor, data: rows, nextCursor: records.length > index + rows.length ? rows.at(-1).id : null });
                }
                assert.equal(request.headers()['x-xsrf-token'], 'synthetic');
                if (request.method() === 'POST') {
                    assert.equal(url.pathname, endpoint);
                    const payload = request.postDataJSON();
                    assert.ok(payload.access === 'write' || payload.access === 'read');
                    assert.deepEqual(Object.keys(payload), ['access']);
                    submissions.push(payload.access);
                    if (issueMode === 'deny') return json({}, 403);
                    if (issueMode === 'lost') {
                        records.unshift(credential(uncertain, payload.access, iso(-0.005), iso(90), null, 'issued'));
                        return route.abort('failed');
                    }
                    if (issueMode === 'reload') {
                        records.unshift(credential(reloadIssue, payload.access, iso(0), iso(90), null, 'issued'));
                        return json({ data: { id: reloadIssue, token: syntheticSecret, expiresAt: iso(90) } }, 201);
                    }
                    if (issueMode === 'foreign-confirmation') {
                        records.unshift(credential(mismatchedIssue, payload.access, iso(0), iso(90), null, 'issued'));
                        listMode = 'foreign'; // Initial preflight was correct, issued response plausible, confirmation is not.
                        return json({ data: { id: mismatchedIssue, token: unknownSecret, expiresAt: iso(90) } }, 201);
                    }
                    if (issueMode === 'malformed') {
                        records.unshift(credential(malformedIssue, payload.access, iso(0), iso(90.01), null, 'issued'));
                        // Exact server record exists but returned token schema is wrong.
                        return json({ data: { id: malformedIssue, token: unknownSecret.slice(1), expiresAt: iso(90.01) } }, 201);
                    }
                    records.unshift(credential(issued, payload.access, iso(-0.01), iso(90), null, 'issued'));
                    return json({ data: { id: issued, token: syntheticSecret, expiresAt: iso(90) } }, 201);
                }
                assert.equal(request.method(), 'DELETE');
                assert.equal(request.postData(), null);
                const id = url.pathname.substring(endpoint.length + 1);
                const record = records.find(item => item.id === id);
                assert.ok(record, 'revoke request must use exact known UUID');
                revocations.push(id);
                if (revokeMode === 'denied') return json({}, 403);
                if (revokeMode === 'session-expired') return json({}, 419);
                record.status = 'revoked';
                record.revokedAt = new Date().toISOString();
                if (revokeMode === 'lost') return route.abort('failed');
                return route.continue();
            });
            const heading = page.getByRole('heading', { name: 'Git credentials', exact: true });
            const refresh = page.getByRole('button', { name: 'Refresh credentials', exact: true });
            const issue = page.getByRole('button', { name: 'Issue credential', exact: true });
            const row = id => page.getByRole('listitem').filter({ hasText: id });
            const revoke = id => row(id).getByRole('button', { name: 'Revoke credential', exact: true });
            const confirmation = page.getByRole('button', { name: 'Confirm revocation', exact: true });
            const review = page.getByLabel('I reviewed unfamiliar credentials', { exact: true });
            const allow = page.getByRole('button', { name: 'Confirm review', exact: true });
            const token = page.getByRole('textbox', { name: 'One-time credential', exact: true });

            // Server-side feature flag is reflected by the real Workspace, not a bypass.
            await page.goto(base + fixture + '?disabled');
            await page.getByRole('heading', { name: 'Repositories', exact: true }).waitFor();
            assert.equal(await heading.count(), 0);
            assert.equal(await issue.count(), 0);
            assert.equal(await token.count(), 0);
            assert.equal(gets, 0, 'disabled Workspace must never fetch credential metadata');

            await page.goto(base + fixture);
            await heading.waitFor();
            await row(existing).waitFor();
            assert.match(await row(existing).textContent(), /Issued.*usability unverified/i);
            assert.match(await row(expired).textContent(), /Expired/);
            assert.equal(await revoke(expired).count(), 0);
            assert.equal(await token.count(), 0);
            await page.getByRole('button', { name: 'Next page', exact: true }).click();
            await row(oldest).waitFor();
            assert.match(await row(oldest).textContent(), /Revoked/);
            assert.equal(await revoke(oldest).count(), 0);
            assert.equal(paged, 1);
            await refresh.click();
            await row(existing).waitFor();

            // Metadata list contract must fail closed on another actor or malformed data.
            for (const mode of ['foreign', 'malformed']) {
                listMode = mode;
                await refresh.click();
                await page.getByRole('alert').last().waitFor();
                await row(existing).waitFor({ state: 'detached' });
                assert.equal(await token.count(), 0);
                assert.equal(await issue.isDisabled(), true);
                await assertSecretNotRendered(page, unknownSecret);
                listMode = 'valid';
                await refresh.click();
                await row(existing).waitFor();
            }

            // Initial mount/reload cannot issue until the current metadata has been reviewed.
            assert.equal(await issue.isDisabled(), true);
            assert.equal(await allow.isDisabled(), true);
            await review.check();
            await allow.click();
            await review.waitFor({ state: 'detached' });
            assert.equal(await issue.isEnabled(), true);

            // Issue through actual controls and keyboard; validate all-clear one-time reveal.
            await page.getByLabel('Credential access', { exact: true }).selectOption('write');
            await issue.focus();
            await issue.press('Enter');
            await token.waitFor();
            assert.equal(await token.inputValue() === syntheticSecret, true, 'only confirmed one-time value is rendered');
            assert.equal(await page.getByRole('heading', { name: 'One-time credential', exact: true })
                .evaluate(element => document.activeElement === element), true, 'keyboard focus reaches one-time disclosure heading');
            assert.equal(await page.getByRole('button', { name: 'Copy credential', exact: true }).count(), 1);
            assert.equal(await issue.isDisabled(), true);
            await assertNoSecretPersistence(page, syntheticSecret);
            await page.getByRole('button', { name: 'Hide credential', exact: true }).focus();
            await page.getByRole('button', { name: 'Hide credential', exact: true }).press('Enter');
            await token.waitFor({ state: 'detached' });
            await assertSecretNotRendered(page, syntheticSecret);
            await assertNoSecretPersistence(page, syntheticSecret);
            await row(issued).waitFor();
            assert.equal(submissions.length, 1);

            // Revoke needs explicit confirmation of the targeted identifier.
            await revoke(issued).focus();
            await revoke(issued).press('Enter');
            await confirmation.waitFor();
            assert.equal(await confirmation.evaluate(element => document.activeElement === element), true, 'keyboard focus reaches revocation confirmation');
            assert.ok(await row(issued).filter({ hasText: 'Revoke this credential? ID' }).count());
            assert.equal(revocations.length, 0);
            await page.getByRole('button', { name: 'Cancel revocation', exact: true }).click();
            await confirmation.waitFor({ state: 'detached' });
            assert.equal(await revoke(issued).evaluate(element => document.activeElement === element), true, 'cancel restores exact row focus');
            assert.equal(revocations.length, 0);
            await revoke(issued).click();
            await confirmation.click();
            await row(issued).filter({ hasText: 'Revoked' }).waitFor();
            assert.deepEqual(revocations, [issued]);
            assert.equal(await revoke(issued).count(), 0);

            // A committed but unconfirmed POST response must not be retried automatically.
            issueMode = 'lost';
            await page.getByLabel('Credential access', { exact: true }).selectOption('read');
            await issue.click();
            await page.getByRole('alert').filter({ hasText: 'Issuance could not be confirmed' }).waitFor();
            assert.equal(submissions.length, 2);
            assert.equal(await token.count(), 0);
            assert.equal(await issue.isDisabled(), true);
            await page.reload();
            await row(uncertain).waitFor();
            assert.equal(await issue.isDisabled(), true, 'unknown issuance must remain review-gated on reload');
            assert.equal(submissions.length, 2);
            await refresh.click();
            await row(uncertain).waitFor();
            assert.equal(await issue.isDisabled(), true);
            assert.equal(await allow.isDisabled(), true);
            await review.check();
            await allow.click();
            await review.waitFor({ state: 'detached' });
            assert.equal(await issue.isEnabled(), true);
            assert.equal(submissions.length, 2);

            // Revoke response lost after server mutation: never assert success or replay blindly.
            revokeMode = 'lost';
            await revoke(uncertain).click();
            await confirmation.click();
            await page.getByRole('alert').filter({ hasText: 'Revocation could not be confirmed' }).waitFor();
            assert.deepEqual(revocations, [issued, uncertain]);
            assert.equal(await token.count(), 0);
            await refresh.click();
            await row(uncertain).filter({ hasText: 'Revoked' }).waitFor();
            assert.equal(await revoke(uncertain).count(), 0);
            assert.deepEqual(revocations, [issued, uncertain]);

            // A malformed POST response also blocks issuance until explicit verified review.
            issueMode = 'malformed';
            await issue.click();
            await page.getByRole('alert').filter({ hasText: 'Issuance could not be confirmed' }).waitFor();
            assert.equal(await issue.isDisabled(), true);
            await assertSecretNotRendered(page, unknownSecret.slice(1));
            await refresh.click();
            await row(malformedIssue).waitFor();
            await review.check();
            await allow.click();
            await review.waitFor({ state: 'detached' });
            assert.equal(await issue.isEnabled(), true);
            assert.equal(submissions.length, 3);

            // A plausible 201 must never reveal plaintext if confirming account metadata is foreign.
            issueMode = 'foreign-confirmation';
            await issue.click();
            await page.getByRole('alert').filter({ hasText: 'Issuance could not be confirmed' }).waitFor();
            assert.equal(await issue.isDisabled(), true);
            assert.equal(await token.count(), 0);
            await assertSecretNotRendered(page, unknownSecret);
            await assertNoSecretPersistence(page, unknownSecret);
            listMode = 'valid';
            await refresh.click();
            await row(mismatchedIssue).waitFor();
            await review.check();
            await allow.click();
            await review.waitFor({ state: 'detached' });
            assert.equal(await issue.isEnabled(), true);
            assert.equal(submissions.length, 4);

            // Explicit deny clears metadata and available controls. Session expiry is separately covered.
            revokeMode = 'denied';
            await revoke(malformedIssue).click();
            await confirmation.click();
            await page.getByRole('alert').filter({ hasText: 'access is no longer available' }).waitFor();
            await row(malformedIssue).waitFor({ state: 'detached' });
            assert.equal(await token.count(), 0);
            assert.equal(await issue.isDisabled(), true);
            assert.deepEqual(revocations, [issued, uncertain, malformedIssue]);

            await page.reload();
            await row(malformedIssue).waitFor();
            revokeMode = 'session-expired';
            await revoke(malformedIssue).click();
            await confirmation.click();
            await page.getByRole('alert').filter({ hasText: 'access is no longer available' }).waitFor();
            await row(malformedIssue).waitFor({ state: 'detached' });
            assert.equal(await issue.isDisabled(), true);
            assert.equal(await token.count(), 0);
            assert.deepEqual(revocations, [issued, uncertain, malformedIssue, malformedIssue]);

            // Session and denied list responses clear old metadata and preserve gate.
            for (const mode of ['denied', 'session-expired']) {
                listMode = 'valid';
                await page.reload();
                await row(malformedIssue).waitFor();
                listMode = mode;
                await refresh.click();
                await page.getByRole('alert').last().waitFor();
                await row(malformedIssue).waitFor({ state: 'detached' });
                assert.equal(await issue.isDisabled(), true);
                assert.equal(await token.count(), 0);
            }
            listMode = 'valid';
            await page.reload();
            await row(malformedIssue).waitFor();

            // Actual navigation must discard a still-visible one-time secret.
            assert.equal(await issue.isDisabled(), true, 'initial credential review remains required after reload');
            await review.check();
            await allow.click();
            await review.waitFor({ state: 'detached' });
            issueMode = 'reload';
            await issue.click();
            await token.waitFor();
            assert.equal(await token.inputValue() === syntheticSecret, true);
            await assertNoSecretPersistence(page, syntheticSecret);
            await page.reload();
            await row(reloadIssue).waitFor();
            assert.equal(await token.count(), 0);
            assert.equal(await issue.isDisabled(), true, 'reloaded metadata is review-gated');
            await assertSecretNotRendered(page, syntheticSecret);
            await assertNoSecretPersistence(page, syntheticSecret);
            assert.equal(submissions.length, 5);

            // Default light even under dark OS; both themes, all three responsive widths.
            await page.getByLabel('Account and appearance', { exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Light', exact: true }).getAttribute('aria-pressed'), 'true');
            for (const mode of ['Dark', 'Light']) {
                await page.getByRole('button', { name: mode, exact: true }).click();
                assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), mode.toLowerCase());
                await assertNoOverflow(page, mode, viewport.width);
            }
            await assertNoSecretPersistence(page, syntheticSecret);
            await assertSecretNotRendered(page, syntheticSecret);
            assert.ok(requests.every(entry => entry.every(value => !value)), 'one-time secret leaked in outgoing request');
            assert.deepEqual(errors, []);
            assert.equal(submissions.length, 5);
            // Browser fixture never invokes real Git or external identity.
            console.log('PASS', viewport.width + '×' + viewport.height, 'gated Workspace, exact actor/metadata and pagination, one-time issue/cleanup, unknown issuance review, revoke confirmation/unknown/denied/expired, both themes, no overflow/errors');
            await context.close();
        }
    } finally {
        if (browser) await browser.close();
        await server.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
