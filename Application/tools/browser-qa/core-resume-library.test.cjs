const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/resume-library/';

(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [coreRoot] })).href);
    const server = await createServer({ root: coreRoot, configFile: path.join(coreRoot, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        const engine = process.env.RF_LIBRARY_ENGINE || 'chromium';
        const selected = { chromium, firefox, webkit }[engine]; assert.ok(selected);
        browser = await selected.launch(engine === 'chromium' ? { executablePath: process.env.RF_CHROMIUM || undefined } : {});
        for (const width of [1280, 390, 320]) for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
            try {
                await context.addInitScript(theme => {
                    const apply = () => { if (document.documentElement) document.documentElement.dataset.theme = theme; };
                    apply(); document.addEventListener('DOMContentLoaded', apply, { once: true });
                }, theme);
                await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                const page = await context.newPage(), errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.goto(base + fixture);
                await page.getByRole('heading', { name: 'Your resume drafts', exact: true }).waitFor();
                if (process.env.RF_LIBRARY_SHOTS) {
                    fs.mkdirSync(process.env.RF_LIBRARY_SHOTS, { recursive: true });
                    await page.screenshot({ path: path.join(process.env.RF_LIBRARY_SHOTS, `library-${width}-${theme}.png`), fullPage: true });
                }
                const search = page.getByRole('searchbox', { name: 'Search resume names', exact: true });
                await search.waitFor({ timeout: 3000 });
                const language = page.getByLabel('Draft language', { exact: true });
                const state = page.getByLabel('Draft status', { exact: true });
                const sort = page.getByLabel('Sort resumes', { exact: true });
                const rows = page.locator('#saved-resume-results > li');
                let requests = 0;
                page.on('request', request => { if (request.headers()['x-inertia'] || request.method() !== 'GET') requests++; });
                await page.getByLabel('Resume name', { exact: true }).fill('Unsubmitted new resume');
                await search.fill('  ENGINEER   koln ');
                assert.equal(await rows.count(), 1);
                await page.getByRole('heading', { name: 'Köln — Software engineer', exact: true }).waitFor();
                await language.selectOption('de'); await state.selectOption('active');
                const open = page.getByRole('link', { name: 'Open German draft: Köln — Software engineer', exact: true });
                assert.equal(await open.getAttribute('href'), '/resumes/00000000-0000-4000-8000-000000000002/drafts/de');
                assert.equal(await rows.getByRole('link', { name: /Open English draft/ }).count(), 0);
                assert.equal(new URL(page.url()).search, '');
                assert.equal(requests, 0);
                await search.fill('strasse'); await state.selectOption('retained');
                assert.equal(await rows.count(), 1);
                assert.equal(await rows.getByRole('link', { name: /Open .* draft/ }).count(), 0);
                await rows.getByRole('link', { name: 'Check recovery availability', exact: true }).waitFor();
                await state.selectOption('active');
                await page.getByRole('heading', { name: 'No matching resumes', exact: true }).waitFor();
                await page.getByRole('button', { name: 'Clear search and filters', exact: true }).click();
                assert.equal(await rows.count(), 6);
                await sort.selectOption('name-asc');
                assert.equal(await rows.first().getByRole('heading').textContent(), 'Berlin — Research');
                await sort.selectOption('name-desc');
                assert.equal(await rows.first().getByRole('heading').textContent(), 'Zürich — Product designer');
                await language.selectOption('de'); await state.selectOption('reclaimed');
                assert.equal(await rows.count(), 1);
                await rows.getByRole('heading', { name: 'Expired archive', exact: true }).waitFor();
                await page.getByRole('button', { name: 'Clear search and filters', exact: true }).click();
                await search.fill('<img src=x onerror=alert(1)>');
                assert.equal(await rows.count(), 0);
                assert.equal(await page.locator('img[src=x]').count(), 0);
                await page.getByRole('button', { name: 'Clear search and filters', exact: true }).click();
                assert.equal(await rows.count(), 6);
                assert.equal(await search.inputValue(), '');
                assert.equal(await page.getByLabel('Resume name', { exact: true }).inputValue(), 'Unsubmitted new resume');
                assert.equal(await page.getByLabel('Content language').inputValue(), 'en');
                const analysis = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
                assert.deepEqual(analysis.violations.map(item => item.id), []);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                let release;
                const pending = new Promise(resolve => { release = resolve; });
                await page.route('**/resumes/**', async route => {
                    const request = route.request();
                    assert.equal(request.method(), 'POST');
                    assert.equal(new URL(request.url()).pathname, '/resumes/00000000-0000-4000-8000-000000000001/drafts');
                    assert.deepEqual(request.postDataJSON(), { locale: 'de', expectedSourceVersion: 1, selectedEntryIds: [] });
                    assert.equal(request.headers()['x-xsrf-token'], 'synthetic');
                    await pending;
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'ResumeIndex', props: { errors: {}, workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } }, resumes: [{ id: '00000000-0000-4000-8000-000000000001', title: 'Zürich — Product designer', locales: ['en', 'de'] }], source: { version: 1, entries: [] } }, url: '/workspace/resumes', version: null }) });
                });
                await search.fill('zurich');
                await page.getByRole('button', { name: 'Start empty German draft', exact: true }).click();
                await page.getByRole('button', { name: 'Creating…', exact: true }).waitFor();
                assert.ok(await search.isDisabled());
                assert.ok(await language.isDisabled());
                release();
                await page.getByRole('link', { name: 'Open German draft: Zürich — Product designer', exact: true }).waitFor();
                assert.equal(await search.inputValue(), 'zurich');
                assert.equal(await page.getByLabel('Resume name', { exact: true }).inputValue(), 'Unsubmitted new resume');
                assert.equal(requests, 1);
                await page.goto(base + fixture + '?empty=1');
                await page.getByText('No resume drafts yet. Create your first one below.', { exact: true }).waitFor();
                assert.equal(await page.getByRole('heading', { name: 'No matching resumes' }).count(), 0);
                await page.goto(base + fixture + '?limit=1');
                await search.fill('Resume 100');
                assert.equal(await rows.count(), 1);
                assert.ok(await page.getByRole('button', { name: 'Create private draft', exact: true }).isDisabled());
                await page.getByRole('button', { name: 'Clear search and filters', exact: true }).click();
                assert.equal(await rows.count(), 100);
                assert.deepEqual(errors, []);
                console.log(`PASS resume library ${engine} ${width}px ${theme}: search, intersecting filters, ordering, exact language links, empty/100-item states and axe`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
