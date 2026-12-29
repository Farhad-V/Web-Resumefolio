const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/application-archive/';
const id = '11111111-1111-4111-8111-111111111111';
const details = `/applications/${id}/details`;
const trash = '/workspace/applications/trash';
(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [coreRoot] })).href);
    const server = await createServer({ root: coreRoot, configFile: path.join(coreRoot, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            const context = await browser.newContext({ viewport });
            try {
                await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                const page = await context.newPage();
                const errors = []; page.on('pageerror', e => errors.push(e.message));
                const app = { id, resumeId: null, company: 'Archive sample', opportunityTitle: 'Developer', status: 'interview', version: 1, canCapture: true, canTrash: true, opportunityUrl: null, coverLetter: 'Recorded preparation', nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin' };
                const item = { id, company: app.company, opportunityTitle: app.opportunityTitle, version: 2, archived: false, restoreUntil: '2030-02-02T12:00:00.000000Z' };
                let attempts = 0;
                await page.route('**/applications/**', async route => {
                    const req = route.request();
                    assert.ok(req.headers()['x-inertia']);
                    assert.equal(req.method(), 'PATCH');
                    assert.equal(new URL(req.url()).pathname, `/applications/${id}/trash`);
                    assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                    attempts++;
                    assert.deepEqual(req.postDataJSON(), { expectedVersion: attempts < 3 ? 1 : 2, trashed: attempts < 3, confirmed: true });
                    const component = attempts === 1 ? 'ApplicationDetails' : 'ApplicationTrash';
                    const props = attempts === 1 ? { application: app, errors: { trash: 'This application changed.' } } : { trash: { items: attempts === 2 ? [item] : [], previous: null, next: null }, errors: {}, status: attempts === 2 ? 'Application moved to trash.' : 'Application recovered.' };
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component, props: { ...props, workspace: null }, url: attempts === 1 ? details : trash, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                });
                await page.goto(base + fixture + '?trash=1');
                const move = page.getByRole('button', { name: 'Move to trash', exact: true });
                const company = page.getByLabel('Company', { exact: true });
                const confirm = page.getByRole('checkbox', { name: 'I confirm moving this application to trash.' });
                await move.waitFor();
                assert.ok(await move.isDisabled());
                await confirm.check();
                await company.fill('Unsaved edit');
                assert.ok(await move.isDisabled());
                await company.fill(app.company);
                await move.click();
                await page.getByText('This application changed.', { exact: true }).waitFor();
                assert.ok(await company.isEnabled());
                await move.click();
                await page.getByRole('heading', { name: 'Application trash', exact: true, level: 1 }).waitFor();
                await page.getByText('Returns to active applications.').waitFor();
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                await page.getByRole('button', { name: 'Recover application', exact: true }).click();
                await page.getByText('No recoverable applications in trash.').waitFor();
                assert.equal(attempts, 3);
                assert.deepEqual(errors, []);
                console.log(`PASS Core trash confirmation, conflict and recovery ${viewport.width}x${viewport.height}`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
