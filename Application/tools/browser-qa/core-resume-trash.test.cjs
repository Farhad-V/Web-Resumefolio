const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/resume-trash/';
const id = '11111111-1111-4111-8111-111111111111';
const editor = `/resumes/${id}/drafts/en`;
const trash = '/workspace/resumes/trash';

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
                const draft = { resumeId: id, title: 'Private resume', locale: 'en', version: 1, entries: [{ id: '22222222-2222-4222-8222-222222222222', text: 'Saved wording' }], selectedArtifactIds: [], selectedYoutubeIds: [], presentation: { template: 'formal', sections: [] } };
                const editorProps = { draft: { ...draft, version: 2, entries: [{ ...draft.entries[0], text: 'Other tab saved wording' }] }, media: { items: [], selected: [], previous: null, next: null }, youtubeLinks: [], renditions: [], uploadedPdf: { current: null, history: [] }, pdfLibrary: { items: [], previous: null, next: null }, pdfDownloads: { version: 1, mode: 'neither', generated: { state: 'disabled', artifactId: null }, uploaded: { state: 'disabled', artifactId: null } } };
                const item = { resumeId: id, title: draft.title, locale: 'en', version: 2, restoreUntil: '2030-02-02T12:00:00.000000Z' };
                const indexProps = { resumes: [{ id, title: draft.title, locales: ['en'], drafts: [{ locale: 'en', version: 1, canTrash: true }] }], source: { version: 1, entries: [] } };
                let attempts = 0;
                let refusals = 0;
                await page.route('**/resumes/**', async route => {
                    const req = route.request();
                    assert.ok(req.headers()['x-inertia']);
                    if (new URL(req.url()).pathname === editor && ['GET', 'PATCH'].includes(req.method())) {
                        if (req.method() === 'PATCH') assert.equal(req.postDataJSON().expectedVersion, 1);
                        await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'ResumeEditor', props: { ...editorProps, workspace: null, errors: req.method() === 'PATCH' ? { draft: 'This draft changed.' } : {} }, url: editor, version: null }) });
                        return;
                    }
                    if (req.method() === 'POST' && new URL(req.url()).pathname === editor + '/pdfs') {
                        refusals++;
                        await route.fulfill({ status: 429, headers: { 'content-type': 'text/html', 'retry-after': '1' }, body: '<html><body>Too Many Requests</body></html>' });
                        return;
                    }
                    assert.equal(req.method(), 'PATCH');
                    assert.equal(new URL(req.url()).pathname, editor + '/trash');
                    assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                    attempts++;
                    assert.deepEqual(req.postDataJSON(), { expectedVersion: attempts < 3 ? 1 : 2, trashed: attempts < 3, confirmed: true });
                    const component = attempts === 1 ? 'ResumeIndex' : 'ResumeTrash';
                    const props = attempts === 1 ? { ...indexProps, errors: { draft: 'This draft changed.' } } : { trash: { items: attempts === 2 ? [item] : [], previous: null, next: null }, errors: {}, status: attempts === 2 ? 'Draft moved to trash.' : 'Private draft recovered.' };
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component, props: { ...props, workspace: null }, url: attempts === 1 ? '/workspace/resumes' : trash, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                });
                await page.goto(base + fixture + '?editor=1&trash=1');
                await page.getByText('PDF versions and downloads', { exact: true }).click();
                assert.equal(await page.locator('.secondary-operations > details').count(), 4);
                assert.equal(await page.getByRole('button', { name: /Move .*draft to trash/ }).count(), 0);
                await page.getByRole('button', { name: 'Generate private draft PDF', exact: true }).click();
                await page.getByText(/Too many requests\. Wait 1 seconds/).waitFor();
                assert.equal(await page.locator('#inertia-error-dialog').count(), 0);
                assert.equal(await page.getByLabel('Content', { exact: true }).inputValue(), 'Saved wording');
                assert.equal(refusals, 1);
                if (viewport.width <= 760) await page.getByRole('button', { name: 'Editor', exact: true }).click();
                await page.getByLabel('Content', { exact: true }).fill('Unsaved wording retained after a conflict');
                await page.getByRole('button', { name: 'Save private draft', exact: true }).click();
                await page.getByText('This draft changed.', { exact: true }).waitFor();
                assert.equal(await page.getByLabel('Content', { exact: true }).inputValue(), 'Unsaved wording retained after a conflict');
                await page.getByRole('link', { name: 'Reload saved state', exact: true }).click();
                await page.waitForFunction(() => document.getElementById('section-content')?.value === 'Other tab saved wording');
                await page.goto(base + fixture);
                await page.getByText('The English draft has publication/application references or unfinished PDF generation and cannot be moved to trash.').waitFor();
                assert.equal(await page.getByRole('button', { name: 'Move English draft to trash' }).count(), 0);
                await page.goto(base + fixture + '?trash=1');
                await page.locator('summary').filter({ hasText: 'Move English draft to trash' }).click();
                const move = page.getByRole('button', { name: 'Move English draft to trash', exact: true });
                const confirm = page.getByRole('checkbox', { name: 'I confirm moving this English draft to trash.' });
                await move.waitFor();
                assert.ok(await move.isDisabled());
                await confirm.check();
                await move.click();
                await page.getByText('This draft changed.', { exact: true }).waitFor();
                assert.ok(await confirm.isEnabled());
                assert.ok(await confirm.isChecked());
                await move.click();
                await page.getByRole('heading', { name: 'Resume draft trash', exact: true, level: 1 }).waitFor();
                await page.getByRole('heading', { name: 'Private resume · English' }).waitFor();
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                await page.getByRole('button', { name: /^Recover draft /, exact: true }).click();
                await page.getByText('No recoverable drafts in trash.').waitFor();
                assert.equal(attempts, 3);
                assert.deepEqual(errors, []);
                console.log(`PASS Core four-panel editor, inline 429, index trash confirmation, conflict and recovery ${viewport.width}x${viewport.height}`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
