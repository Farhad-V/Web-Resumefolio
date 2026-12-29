const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/resume-source/';
const id = n => `00000000-0000-4000-8000-${n.toString(16).padStart(12, '0')}`;

(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [coreRoot] })).href);
    const server = await createServer({ root: coreRoot, configFile: path.join(coreRoot, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen(); const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        const engine = process.env.RF_SOURCE_ENGINE || 'chromium', selected = { chromium, firefox, webkit }[engine]; assert.ok(selected);
        browser = await selected.launch(engine === 'chromium' ? { executablePath: process.env.RF_CHROMIUM || undefined } : {});
        const inlineOnly = process.env.RF_SOURCE_INLINE_ONLY === '1';
        for (const width of inlineOnly ? [1280] : [1280, 390, 320]) for (const theme of inlineOnly ? ['light'] : ['light', 'dark']) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
            try {
                await context.addInitScript(theme => { const apply = () => { if (document.documentElement) document.documentElement.dataset.theme = theme; }; apply(); document.addEventListener('DOMContentLoaded', apply, { once: true }); }, theme);
                await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                const page = await context.newPage(), errors = []; page.on('pageerror', e => errors.push(e.message));
                if (!inlineOnly) {
                    await page.goto(base + fixture);
                    await page.getByRole('heading', { name: 'Review profile changes', exact: true }).waitFor();
                    assert.ok(await page.locator('button[type=submit]').isDisabled());
                    if (process.env.RF_SOURCE_SHOTS) { fs.mkdirSync(process.env.RF_SOURCE_SHOTS, { recursive: true }); await page.screenshot({ path: path.join(process.env.RF_SOURCE_SHOTS, `source-${width}-${theme}.png`), fullPage: true }); }
                    await page.getByRole('checkbox', { name: 'Show unchanged entries', exact: true }).check();
                    assert.ok(await page.getByRole('checkbox', { name: 'Unchanged entry 4', exact: true }).isDisabled());
                    assert.ok(await page.getByRole('checkbox', { name: 'Protected independent entry 5', exact: true }).isDisabled());
                    await page.getByRole('checkbox', { name: 'Show unchanged entries', exact: true }).uncheck();
                    assert.equal(await page.getByRole('checkbox', { name: 'Unchanged entry 4', exact: true }).count(), 0);
                    await page.getByRole('checkbox', { name: 'Replace entry 1', exact: true }).focus();
                    await page.keyboard.press('Space');
                    assert.ok(await page.getByRole('checkbox', { name: 'Replace entry 1', exact: true }).isChecked());
                    await page.getByRole('checkbox', { name: 'Remove entry 3', exact: true }).check();
                    const analysis = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
                    assert.deepEqual(analysis.violations.map(item => item.id), []);
                    let release; const pending = new Promise(resolve => { release = resolve; }); let writes = 0;
                    await page.route('**/resumes/**', async route => {
                        const req = route.request();
                        if (req.method() === 'POST') {
                            writes++; assert.equal(new URL(req.url()).pathname, `/resumes/${id(10)}/drafts/de/apply`);
                            assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                            assert.deepEqual(req.postDataJSON(), { expectedVersion: 4, expectedSourceVersion: 7, selectedEntryIds: [id(1), id(3)] }); await pending;
                        } else assert.equal(req.method(), 'GET');
                        await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'ResumeSource', props: { workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } }, draft: { resumeId: id(10), title: 'Köln — Product designer', locale: 'de', version: 5, entries: [{ id: id(1), text: 'Other saved wording.' }] }, sourceVersion: 8, changes: [{ id: id(1), draftText: 'Other saved wording.', sourceText: 'New source wording.', protectedOverride: false }], errors: req.method() === 'POST' ? { draft: 'The saved draft changed. Reload the comparison.' } : {} }, url: `/resumes/${id(10)}/drafts/de/source`, version: null }) });
                    });
                    await page.getByRole('button', { name: 'Apply 2 selected entries', exact: true }).click();
                    await page.getByRole('button', { name: 'Applying…', exact: true }).waitFor();
                    assert.ok(await page.getByRole('checkbox', { name: 'Replace entry 1', exact: true }).isDisabled());
                    release(); await page.getByText('The saved draft changed. Reload the comparison.', { exact: true }).waitFor();
                    assert.equal(writes, 1);
                    assert.ok(await page.locator('button[type=submit]').isDisabled());
                    await page.getByRole('link', { name: 'Reload saved state', exact: true }).click();
                    await page.getByText('The saved draft changed. Reload the comparison.', { exact: true }).waitFor({ state: 'hidden' });
                    await page.getByText('Draft revision 5 · Profile revision 8', { exact: true }).waitFor();
                    assert.ok(!await page.getByRole('checkbox', { name: 'Replace entry 1', exact: true }).isChecked());
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                    await page.unroute('**/resumes/**');
                    await page.goto(base + fixture + '?empty=1');
                    await page.getByText('Both the profile and this draft are empty. There are no entries to compare.', { exact: true }).waitFor();
                    assert.ok(await page.locator('button[type=submit]').isDisabled());
                    if (width === 1280 && theme === 'light') {
                        await page.goto(base + fixture + '?limit=1');
                        await page.getByRole('checkbox', { name: 'Add entry 101', exact: true }).check();
                        await page.getByText('A draft can hold up to 100 entries. Deselect additions or include eligible removals.', { exact: true }).waitFor();
                        assert.ok(await page.locator('button[type=submit]').isDisabled());
                        await page.getByRole('checkbox', { name: 'Remove entry 100', exact: true }).check();
                        assert.ok(await page.locator('button[type=submit]').isEnabled());
                    }
                }
                let reads = 0;
                await page.route('**/resumes/**/source', async route => {
                    const req = route.request(); assert.equal(req.method(), 'GET'); assert.equal(req.headers()['x-inertia'], 'true'); reads++;
                    if (reads === 2) { await route.fulfill({ status: 503, body: 'Synthetic unavailable comparison' }); return; }
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'ResumeSource', props: { draft: { version: reads === 4 ? 2 : 1 }, sourceVersion: 7 + reads, changes: [{ id: '22222222-2222-4222-8222-222222222222', draftText: 'Saved wording', sourceText: 'Refreshed profile wording.', protectedOverride: reads === 3 }] } }) });
                });
                await page.goto(base + '/tests/browser/resume-trash/?editor=1');
                await page.getByText('Review profile changes', { exact: true }).click();
                const apply = page.getByRole('button', { name: 'Apply to this draft', exact: true });
                await page.getByText('Comparison refreshed. Applying changes edits this draft only; save separately.', { exact: true }).waitFor(); assert.ok(await apply.isEnabled());
                await page.getByRole('button', { name: 'Refresh comparison', exact: true }).click();
                await page.getByText('Comparison could not be loaded. Refresh and try again, or reopen your signed-in draft.', { exact: true }).waitFor();
                assert.ok(await apply.isDisabled(), 'failed refresh must invalidate the previous comparison');
                assert.equal(await page.locator('#source-current').textContent(), 'Saved wording');
                await page.getByRole('button', { name: 'Refresh comparison', exact: true }).click();
                await page.getByText('Independent draft wording is protected. Edit it directly in the editor.', { exact: true }).waitFor(); assert.ok(await apply.isDisabled());
                await page.getByRole('button', { name: 'Refresh comparison', exact: true }).click();
                await page.getByText('The saved draft changed. Reload your draft before applying profile changes.', { exact: true }).waitFor(); assert.ok(await apply.isDisabled());
                await page.getByRole('button', { name: 'Refresh comparison', exact: true }).click();
                await page.getByText('Comparison refreshed. Applying changes edits this draft only; save separately.', { exact: true }).waitFor(); await apply.click();
                assert.equal(await page.getByLabel('Content', { exact: true }).inputValue(), 'Refreshed profile wording.');
                await page.getByText('Unsaved changes', { exact: true }).waitFor(); assert.equal(reads, 5);
                assert.deepEqual(errors, []);
                console.log(`PASS source comparison ${engine} ${width}px ${theme}: selection, conflict, failed refresh, independent/stale guards and local-only apply`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
