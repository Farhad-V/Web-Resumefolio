const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/application-archive/';
const id = '11111111-1111-4111-8111-111111111111';
const details = `/applications/${id}/details`;
(async () => {
    // Real Inertia page and forms; controlled responses. Laravel feature tests cover persistence and authorization.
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
                let app = { id, resumeId: null, company: 'Archive sample', opportunityTitle: 'Developer', status: 'interview', version: 1, canCapture: true, opportunityUrl: null, coverLetter: 'Recorded preparation', nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin' };
                let conflict = true, attempts = 0;
                await page.route('**/applications/**', async route => {
                    const req = route.request();
                    const payload = (errors = {}, status = '') => route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component: 'ApplicationDetails', props: { application: app, status, errors, workspace: null }, url: details, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                    assert.ok(req.headers()['x-inertia']);
                    if (req.method() === 'GET') return payload();
                    assert.equal(req.method(), 'PATCH');
                    assert.equal(new URL(req.url()).pathname, `/applications/${id}/archive`);
                    assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                    const body = req.postDataJSON(); attempts++;
                    assert.deepEqual(body, { expectedVersion: app.version, archived: app.canCapture });
                    if (conflict) { conflict = false; return payload({ archive: 'This application changed. Reload its saved state.' }); }
                    app = { ...app, canCapture: !body.archived, version: app.version + 1 };
                    return payload({}, body.archived ? 'Application archived. Recorded history is preserved.' : 'Application restored.');
                });
                await page.goto(base + fixture);
                const archive = page.getByRole('button', { name: 'Archive application', exact: true });
                const company = page.getByLabel('Company', { exact: true });
                await archive.waitFor();
                await company.fill('Unsaved edit');
                assert.ok(await archive.isDisabled());
                await company.fill('Archive sample');
                await archive.click();
                await page.getByRole('alert').getByText(/This application changed/).waitFor();
                assert.equal(await company.isEnabled(), true);
                await page.getByRole('link', { name: 'Reload saved state' }).click();
                await page.getByRole('alert').waitFor({ state: 'hidden' });
                await archive.click();
                await page.getByText('Application archived. Recorded history is preserved.', { exact: true }).waitFor();
                assert.ok(await company.isDisabled());
                assert.ok(await page.getByRole('button', { name: 'Save application details' }).isDisabled());
                assert.equal(await page.getByLabel('Follow-up date (optional)').inputValue(), '2030-01-02');
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                await page.getByRole('button', { name: 'Restore application', exact: true }).click();
                await page.getByText('Application restored.', { exact: true }).waitFor();
                assert.ok(await company.isEnabled());
                assert.equal(await company.inputValue(), 'Archive sample');
                assert.equal(attempts, 3);
                assert.deepEqual(errors, []);
                console.log(`PASS Core archive and restore ${viewport.width}x${viewport.height}`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
