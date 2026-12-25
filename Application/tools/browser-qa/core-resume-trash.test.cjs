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
                const editorProps = { draft, canTrash: true, media: { items: [], selected: [], previous: null, next: null }, youtubeLinks: [], renditions: [], uploadedPdf: { current: null, history: [] }, pdfLibrary: { items: [], previous: null, next: null }, pdfDownloads: { version: 1, mode: 'neither', generated: { state: 'disabled', artifactId: null }, uploaded: { state: 'disabled', artifactId: null } } };
                const item = { resumeId: id, title: draft.title, locale: 'en', version: 2, restoreUntil: '2030-02-02T12:00:00.000000Z' };
                let attempts = 0;
                await page.route('**/resumes/**', async route => {
                    const req = route.request();
                    assert.ok(req.headers()['x-inertia']);
                    assert.equal(req.method(), 'PATCH');
                    assert.equal(new URL(req.url()).pathname, editor + '/trash');
                    assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                    attempts++;
                    assert.deepEqual(req.postDataJSON(), { expectedVersion: attempts < 3 ? 1 : 2, trashed: attempts < 3, confirmed: true });
                    const component = attempts === 1 ? 'ResumeEditor' : 'ResumeTrash';
                    const props = attempts === 1 ? { ...editorProps, errors: { draft: 'This draft changed.' } } : { trash: { items: attempts === 2 ? [item] : [], previous: null, next: null }, errors: {}, status: attempts === 2 ? 'Draft moved to trash.' : 'Private draft recovered.' };
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component, props: { ...props, workspace: null }, url: attempts === 1 ? editor : trash, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                });
                await page.goto(base + fixture);
                await page.getByText('Drafts with publication or application references, or unfinished PDF generation, cannot be moved to trash.').waitFor();
                assert.equal(await page.getByRole('button', { name: 'Move draft to trash' }).count(), 0);
                await page.goto(base + fixture + '?trash=1');
                const move = page.getByRole('button', { name: 'Move draft to trash', exact: true });
                const content = page.getByLabel('Section content', { exact: true });
                const confirm = page.getByRole('checkbox', { name: 'I confirm moving this draft to trash.' });
                await move.waitFor();
                assert.ok(await move.isDisabled());
                await confirm.check();
                await content.fill('Unsaved edit');
                assert.ok(await move.isDisabled());
                await content.fill(draft.entries[0].text);
                await move.click();
                await page.getByText('This draft changed.', { exact: true }).waitFor();
                assert.ok(await content.isEnabled());
                await move.click();
                await page.getByRole('heading', { name: 'Resume draft trash', exact: true, level: 1 }).waitFor();
                await page.getByRole('heading', { name: 'Private resume · English' }).waitFor();
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                await page.getByRole('button', { name: 'Recover draft', exact: true }).click();
                await page.getByText('No recoverable drafts in trash.').waitFor();
                assert.equal(attempts, 3);
                assert.deepEqual(errors, []);
                console.log(`PASS Core resume trash confirmation, conflict and recovery ${viewport.width}x${viewport.height}`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
