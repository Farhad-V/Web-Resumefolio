const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const root = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/application-progress/';
const id = '11111111-1111-4111-8111-111111111111';
const progress = `/applications/${id}/progress`;
const workspace = { accountLabel: 'Fictional QA account', canAdmin: false, forge: { state: 'not_entitled', url: null } };
const application = { id, company: 'Fictional Company', opportunityTitle: 'Developer', status: 'interview', version: 3, offerOutcome: null, canChange: true, materialState: 'incomplete', materialCount: 0, history: { items: [], previous: null, next: null } };
(async () => {
    // Real React/Inertia progress page. Every mutation is intercepted; no Laravel or employer is contacted.
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [root] })).href);
    const server = await createServer({ root, configFile: path.join(root, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            for (const failure of ['network', 'http', 'conflict', 'validation']) {
                const context = await browser.newContext({ viewport, timezoneId: 'Europe/Berlin' });
                try {
                    const page = await context.newPage();
                    const errors = []; page.on('pageerror', e => errors.push(e.message));
                    await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                    let writes = 0, reads = 0;
                    let operation;
                    await page.route('**/applications/**/progress', route => {
                        const req = route.request();
                        assert.equal(new URL(req.url()).pathname, progress);
                        if (req.method() === 'GET') {
                            reads++;
                            assert.equal(req.headers()['x-inertia'], undefined, 'Deliberate saved-state check is a full navigation');
                            return route.fulfill({ status: 302, headers: { location: base + fixture + '?recovered=1' }, body: '' });
                        }
                        assert.equal(req.method(), 'POST');
                        assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                        const data = req.postDataJSON();
                        assert.match(data.operationId, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i);
                        operation ??= data.operationId;
                        assert.deepEqual(data, { operationId: operation, expectedVersion: 3, status: 'offer', offerOutcome: 'accepted', reason: 'Fictional reason', effectiveAt: '', confirmed: true });
                        writes++;
                        if (failure === 'network') return route.abort('failed');
                        if (failure === 'http') return route.fulfill({ status: 503, body: 'Unavailable' });
                        const rejected = failure === 'conflict' ? { progress: 'This application changed. Reload its progress.' } : { reason: 'Check the reason.' };
                        const event = { id: '22222222-2222-4222-8222-222222222222', actorId: id, version: 4, fromStatus: 'interview', toStatus: 'offer', fromOfferOutcome: null, toOfferOutcome: 'accepted', reason: 'Fictional reason', effectiveAt: '2026-12-30T12:00:00Z', recordedAt: '2026-12-31T12:00:00Z' };
                        const saved = writes === 2 ? { ...application, status: 'offer', offerOutcome: 'accepted', version: 4, history: { items: [event], previous: null, next: null } } : application;
                        return route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component: 'ApplicationProgress', props: { workspace, application: saved, errors: writes === 1 ? rejected : {}, status: writes === 2 ? 'Progress recorded. Actual material records are unchanged.' : null }, url: progress, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                    });
                    await page.goto(base + fixture);
                    await page.getByRole('heading', { name: 'Application progress', exact: true }).waitFor();
                    const state = page.getByLabel('New status'), reason = page.getByLabel('Reason (optional)');
                    const confirm = page.getByRole('checkbox', { name: 'I confirm this manual progress event. It will be added to history.' });
                    const submit = page.getByRole('button', { name: 'Record progress event', exact: true });
                    assert.ok(await submit.isDisabled());
                    await state.selectOption('offer');
                    await page.getByLabel('Offer outcome (optional)').selectOption('accepted');
                    await reason.fill('Fictional reason');
                    await confirm.check();
                    await submit.click();
                    const heading = page.getByRole('heading', { name: failure === 'network' || failure === 'http' ? 'Progress could not be confirmed' : 'Progress request was not accepted', exact: true });
                    await heading.waitFor();
                    await page.waitForFunction(() => document.activeElement?.getAttribute('role') === 'alert');
                    assert.equal(await reason.inputValue(), 'Fictional reason');
                    assert.ok(await submit.isDisabled());
                    assert.equal(await page.getByText('No progress events recorded yet.').count(), 1);
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                    if (failure !== 'validation') {
                        assert.ok(await reason.isDisabled());
                        assert.equal(await page.getByRole('link', { name: 'Check saved progress' }).getAttribute('href'), progress);
                        await page.locator('form').evaluate(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
                        assert.equal(writes, 1);
                        await page.getByRole('link', { name: 'Check saved progress' }).click();
                        await page.getByText('Saved by server.', { exact: true }).waitFor();
                        assert.equal(reads, 1);
                        assert.equal(writes, 1);
                        assert.equal(await reason.inputValue(), '');
                        assert.ok(await reason.isEnabled());
                        assert.ok(await submit.isDisabled());
                        assert.equal(await heading.count(), 0);
                    } else {
                        assert.equal(await confirm.isChecked(), false);
                        assert.ok(await reason.isEnabled());
                        await confirm.check(); await submit.click();
                        await page.getByText('Progress recorded. Actual material records are unchanged.', { exact: true }).waitFor();
                        assert.equal(writes, 2);
                        assert.ok(await submit.isDisabled());
                        assert.equal(await page.getByText('Fictional reason', { exact: true }).count(), 1);
                    }
                    assert.deepEqual(errors, []);
                    console.log(`PASS Progress ${failure} outcome ${viewport.width}: exact payload, confirmed-only, feedback/focus and safe recovery`);
                } finally { await context.close(); }
            }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
