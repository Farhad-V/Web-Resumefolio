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
        // An unknown mutation outcome must lock all three versioned application writes.
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            for (const kind of ['details', 'archive', 'trash']) {
                for (const failure of kind === 'details' ? ['network', 'http', 'conflict'] : ['network', 'http']) {
                    const context = await browser.newContext({ viewport });
                    try {
                        await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                        const page = await context.newPage();
                        const errors = []; page.on('pageerror', e => errors.push(e.message));
                        let writes = 0, reads = 0;
                        await page.route('**/applications/**', route => {
                            const req = route.request();
                            if (req.method() === 'GET') {
                                reads++;
                                const pathname = new URL(req.url()).pathname;
                                assert.equal(pathname, kind === 'trash' ? '/workspace/applications/trash' : `/applications/${id}`);
                                assert.equal(req.headers()['x-inertia'], undefined);
                                return route.fulfill({ status: 302, headers: { location: base + fixture + '?recovered=1' + (kind === 'archive' ? '&recoveredArchive=1' : '') }, body: '' });
                            }
                            assert.equal(req.method(), 'PATCH');
                            const path = new URL(req.url()).pathname;
                            assert.equal(path, `/applications/${id}/${kind}`);
                            assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                            const expected = kind === 'details' ? { expectedVersion: 1, company: 'Preserve local wording', opportunityTitle: 'Developer', opportunityUrl: '', coverLetter: 'Recorded preparation', nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin' } : kind === 'archive' ? { expectedVersion: 1, archived: true } : { expectedVersion: 1, trashed: true, confirmed: true };
                            assert.deepEqual(req.postDataJSON(), expected);
                            writes++;
                            if (failure === 'network') return route.abort('failed');
                            if (failure === 'http') return route.fulfill({ status: 503, body: 'Unavailable' });
                            return route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component: 'ApplicationDetails', props: { workspace: null, errors: { details: 'This application changed. Reload saved details.' }, application: { id, resumeId: null, company: 'Archive sample', opportunityTitle: 'Developer', status: 'interview', version: 1, canCapture: true, canTrash: true, opportunityUrl: null, coverLetter: 'Recorded preparation', nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin' } }, url: details, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                        });
                        await page.route('**/workspace/applications/trash', route => {
                            assert.equal(kind, 'trash');
                            assert.equal(route.request().method(), 'GET');
                            assert.equal(route.request().headers()['x-inertia'], undefined);
                            reads++;
                            return route.fulfill({ status: 302, headers: { location: base + fixture + '?recoveredTrash=1' }, body: '' });
                        });
                        await page.goto(base + fixture + '?trash=1');
                        const company = page.getByLabel('Company', { exact: true });
                        const save = page.getByRole('button', { name: 'Save application details', exact: true });
                        const archive = page.getByRole('button', { name: 'Archive application', exact: true });
                        const trash = page.getByRole('button', { name: 'Move to trash', exact: true });
                        await save.waitFor();
                        if (kind === 'details') { await company.fill('Preserve local wording'); await save.click(); }
                        else if (kind === 'archive') await archive.click();
                        else { await page.getByRole('checkbox', { name: 'I confirm moving this application to trash.' }).check(); await trash.click(); }
                        const heading = page.getByRole('heading', { name: failure === 'conflict' ? 'Application details changed' : 'Application change could not be confirmed', exact: true });
                        await heading.waitFor();
                        await page.waitForFunction(() => document.activeElement?.getAttribute('role') === 'alert');
                        assert.equal(await company.inputValue(), kind === 'details' ? 'Preserve local wording' : 'Archive sample');
                        for (const button of [save, archive, trash]) assert.ok(await button.isDisabled());
                        await page.locator('form').evaluateAll(forms => forms.forEach(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))));
                        assert.equal(writes, 1);
                        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                        const reload = page.getByRole('link', { name: kind === 'trash' ? 'Check application trash' : 'Check saved application', exact: true });
                        assert.equal(await reload.getAttribute('href'), kind === 'trash' ? '/workspace/applications/trash' : `/applications/${id}`);
                        if (kind === 'trash') assert.equal(await page.getByRole('link', { name: 'Check saved applications', exact: true }).getAttribute('href'), '/workspace/applications');
                        await reload.click();
                        if (kind === 'trash') {
                            await page.getByRole('heading', { name: 'Application trash', exact: true }).waitFor();
                            await page.getByRole('heading', { name: 'Archive sample · Developer', exact: true }).waitFor();
                        } else {
                            await company.waitFor();
                            assert.equal(await company.inputValue(), 'Saved by server');
                            assert.equal(await save.isEnabled(), kind !== 'archive');
                            if (kind === 'archive') await page.getByRole('button', { name: 'Restore application', exact: true }).waitFor();
                        }
                        assert.equal(await heading.count(), 0);
                        assert.equal(reads, 1);
                        assert.equal(writes, 1);
                        assert.deepEqual(errors, []);
                        console.log(`PASS Application ${kind} ${failure} outcome ${viewport.width}: exact payload, lock, deliberate fresh check`);
                    } finally { await context.close(); }
                }
            }
        }
        // The dated reminder shares the existing versioned mutation lock and requires consent.
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            for (const uncertain of [false, true]) {
                const context = await browser.newContext({ viewport });
                try {
                    await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                    const page = await context.newPage(); const errors = []; page.on('pageerror', e => errors.push(e.message));
                    let writes = 0;
                    await page.route('**/applications/**', route => {
                        const req = route.request();
                        if (req.method() === 'GET') return route.fulfill({ status: 302, headers: { location: base + fixture + '?recovered=1&completedReminder=1' }, body: '' });
                        assert.equal(req.method(), 'PATCH');
                        assert.equal(new URL(req.url()).pathname, `/applications/${id}/reminder`);
                        assert.deepEqual(req.postDataJSON(), { expectedVersion: 1, confirmed: true });
                        writes++;
                        if (uncertain) return route.abort('failed');
                        return route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component: 'ApplicationDetails', props: { workspace: null, errors: {}, application: { id, resumeId: null, company: 'Archive sample', opportunityTitle: 'Developer', status: 'interview', version: 2, canCapture: true, opportunityUrl: null, coverLetter: 'Recorded preparation', nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin', reminderState: 'completed' } }, url: details, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                    });
                    await page.goto(base + fixture + '?reminder=1');
                    const complete = page.getByRole('button', { name: 'Mark follow-up complete', exact: true });
                    await complete.waitFor(); assert.ok(await complete.isDisabled());
                    await page.getByLabel('I confirm completing this follow-up.').check();
                    const company = page.getByLabel('Company', { exact: true });
                    await company.fill('Unsaved edit'); assert.ok(await complete.isDisabled());
                    await company.fill('Archive sample'); await complete.click();
                    if (uncertain) {
                        await page.getByRole('heading', { name: 'Application change could not be confirmed' }).waitFor();
                        assert.ok(await complete.isDisabled()); assert.ok(await page.getByRole('button', { name: 'Save application details' }).isDisabled());
                        await complete.locator('xpath=ancestor::form').evaluate(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
                        assert.equal(writes, 1);
                        await page.getByRole('link', { name: 'Check saved application', exact: true }).click();
                    }
                    await page.getByText('Follow-up completed · 2030-01-02 · Europe/Berlin', { exact: true }).waitFor();
                    assert.equal(await complete.count(), 0);
                    assert.equal(await page.getByLabel('Follow-up date (optional)').inputValue(), '2030-01-02');
                    assert.equal(writes, 1); assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); assert.deepEqual(errors, []);
                    console.log(`PASS Completion ${uncertain ? 'uncertain/reload' : 'confirmed'} ${viewport.width}: consent, version, preserved detail`);
                } finally { await context.close(); }
            }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
