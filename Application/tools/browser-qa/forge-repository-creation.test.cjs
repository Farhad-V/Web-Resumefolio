const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const forgeRoot = path.resolve(__dirname, '../../ProjectForge');
const existing = '11111111-1111-4111-8111-111111111111';
const denied = '22222222-2222-4222-8222-222222222222';
const created = '33333333-3333-4333-8333-333333333333';

(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [forgeRoot] })).href);
    const server = await createServer({
        root: forgeRoot,
        configFile: path.join(forgeRoot, 'tests/browser/issue-workspace/vite.config.mjs'),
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
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            const submissions = [];
            let statusChecks = 0;
            await page.route('**/workspace/repositories**', async route => {
                const request = route.request();
                const url = new URL(request.url());
                const json = (body, status = 200) => route.fulfill({ status, json: body });
                if (request.method() === 'POST') {
                    assert.equal(url.pathname, '/workspace/repositories');
                    submissions.push({ key: request.headers()['idempotency-key'], payload: request.postDataJSON() });
                    assert.equal(request.headers()['x-xsrf-token'], 'synthetic');
                    if (submissions.length === 1) return route.abort('failed');
                    return json({ data: { id: created, state: 'provisioning' } }, 202);
                }
                assert.equal(request.method(), 'GET');
                if (url.pathname.endsWith(`/${denied}/provisioning`)) return json({}, 403);
                assert.ok(url.pathname.endsWith(`/${existing}/provisioning`));
                if (++statusChecks === 1) return json({}, 503);
                if (statusChecks === 2) return json({ data: { id: denied, displayName: 'Wrong response identity', state: 'active' } });
                return json({ data: { id: existing, displayName: 'Synthetic existing request', state: 'active' } });
            });
            await page.goto(base + '/tests/browser/repository-creation/');
            await page.getByText('Synthetic existing request', { exact: true }).waitFor();
            await page.getByText('Create repository', { exact: true }).click();
            const name = page.getByLabel('Repository name', { exact: true });
            await name.fill('Synthetic new repository');
            await page.getByRole('button', { name: 'Request repository', exact: true }).click();
            await page.getByRole('alert').filter({ hasText: 'Your request could not be confirmed' }).waitFor();
            assert.equal(await name.evaluate(element => element.readOnly), true);
            await page.getByRole('button', { name: 'Retry same request', exact: true }).click();
            await page.getByText('Request received. Setup is pending; Git is not available yet.', { exact: true }).waitFor();
            assert.equal(submissions.length, 2);
            assert.deepEqual(submissions[0], submissions[1]);
            assert.match(submissions[0].key, /^repository-/);
            assert.deepEqual(submissions[0].payload, { displayName: 'Synthetic new repository' });
            const newRow = page.getByRole('listitem').filter({ hasText: 'Synthetic new repository' });
            assert.match(await newRow.textContent(), /Setup pending.*Git is not available yet/);

            const existingRow = page.getByRole('listitem').filter({ hasText: 'Synthetic existing request' });
            await existingRow.getByRole('button', { name: 'Check status', exact: true }).focus();
            await existingRow.getByRole('button', { name: 'Check status', exact: true }).press('Enter');
            await existingRow.getByRole('alert').filter({ hasText: 'Status could not be confirmed' }).waitFor();
            const unknown = existingRow.getByRole('status').filter({ hasText: 'Current setup status is unconfirmed' });
            await unknown.waitFor();
            assert.equal(await unknown.evaluate(element => document.activeElement === element), true);
            assert.equal(await existingRow.getByRole('link', { name: 'View repositories' }).count(), 0);
            await existingRow.getByRole('button', { name: 'Check status', exact: true }).click();
            await existingRow.getByRole('alert').filter({ hasText: 'Status could not be confirmed' }).waitFor();
            assert.equal(await page.getByText('Wrong response identity', { exact: true }).count(), 0);
            assert.equal(await existingRow.getByRole('link', { name: 'View repositories' }).count(), 0);
            await existingRow.getByRole('button', { name: 'Check status', exact: true }).click();
            const confirmed = existingRow.getByRole('status').filter({ hasText: 'Setup confirmed' });
            await confirmed.waitFor();
            assert.equal(await confirmed.evaluate(element => document.activeElement === element), true);
            assert.equal(await existingRow.getByRole('link', { name: 'View repositories' }).count(), 1);

            await page.getByRole('listitem').filter({ hasText: 'Synthetic denied request' })
                .getByRole('button', { name: 'Check status', exact: true }).click();
            const unavailable = page.getByRole('listitem').filter({ hasText: 'Repository request unavailable' });
            await unavailable.getByRole('alert').filter({ hasText: 'no longer available to your current session' }).waitFor();
            const accessStatus = unavailable.getByRole('status');
            assert.equal(await accessStatus.evaluate(element => document.activeElement === element), true);
            assert.equal(await page.getByText('Synthetic denied request', { exact: true }).count(), 0);
            assert.equal(await unavailable.getByRole('button', { name: 'Check status', exact: true }).count(), 0);
            assert.equal(await unavailable.getByRole('link', { name: 'Reload repositories', exact: true }).count(), 1);
            assert.equal(statusChecks, 3);
            await page.getByLabel('Account and appearance', { exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Light', exact: true }).getAttribute('aria-pressed'), 'true');
            for (const mode of ['Dark', 'Light']) {
                await page.getByRole('button', { name: mode, exact: true }).click();
                assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), mode.toLowerCase());
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${mode} overflow at ${viewport.width}`);
            }
            assert.deepEqual(errors, []);
            console.log(`PASS ${viewport.width}×${viewport.height}: same-request retry, pending, unconfirmed, identity mismatch, active, denied, focus, light/dark, no overflow/errors`);
            await context.close();
        }
    } finally {
        if (browser) await browser.close();
        await server.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
