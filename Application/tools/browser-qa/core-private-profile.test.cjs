const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/private-profile/';
const id = '11111111-1111-4111-8111-111111111111';

(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [coreRoot] })).href);
    const server = await createServer({ root: coreRoot, configFile: path.join(coreRoot, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        const engine = process.env.RF_PROFILE_ENGINE || 'chromium';
        const selected = { chromium, firefox, webkit }[engine];
        assert.ok(selected, 'Select chromium, firefox or webkit');
        browser = await selected.launch(engine === 'chromium' ? { executablePath: process.env.RF_CHROMIUM || undefined } : {});
        for (const width of [1280, 390, 320]) for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({ viewport: { width, height: width === 1280 ? 900 : 844 }, reducedMotion: 'reduce' });
            try {
                await context.addInitScript(theme => {
                    const apply = () => { if (document.documentElement) document.documentElement.dataset.theme = theme; };
                    apply(); document.addEventListener('DOMContentLoaded', apply, { once: true });
                }, theme);
                await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                const page = await context.newPage();
                const errors = []; page.on('pageerror', e => errors.push(e.message));
                let attempts = 0, releaseSave;
                const pending = new Promise(resolve => { releaseSave = resolve; });
                const workspace = { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } };
                let saved;
                await page.route('**/profiles/**', async route => {
                    const request = route.request();
                    let profile, responseErrors = {}, status;
                    if (request.method() === 'PATCH') {
                        attempts++;
                        assert.equal(request.headers()['x-xsrf-token'], 'synthetic');
                        const body = request.postDataJSON();
                        assert.equal(body.expectedVersion, attempts === 1 ? 1 : attempts === 2 ? 2 : 3);
                        assert.deepEqual(Object.keys(body).sort(), ['entries', 'expectedVersion']);
                        if (attempts === 1) {
                            await pending;
                            saved = body.entries;
                            profile = { id, version: 2, entries: saved };
                            status = 'Your private profile was saved.';
                        } else if (attempts === 2) {
                            responseErrors = { expectedVersion: 'This profile changed. Your unsaved entries remain here; reload the saved profile before trying again.' };
                            profile = { id, version: 3, entries: [{ id: saved[0].id, text: 'Other session saved wording.' }] };
                        } else {
                            responseErrors = { 'entries.0.text': 'Review this professional entry.' };
                            profile = { id, version: 3, entries: [{ id: saved[0].id, text: 'Other session saved wording.' }] };
                        }
                    } else {
                        assert.equal(request.method(), 'GET');
                        profile = { id, version: 3, entries: [{ id: saved[0].id, text: 'Other session saved wording.' }] };
                    }
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'PrivateProfile', props: { profile, workspace, errors: responseErrors, status }, url: `/profiles/${id}`, version: null }) });
                });
                await page.goto(base + fixture);
                await page.getByRole('heading', { name: 'Your private profile', exact: true }).waitFor();
                if (process.env.RF_PROFILE_SHOTS) {
                    fs.mkdirSync(process.env.RF_PROFILE_SHOTS, { recursive: true });
                    await page.screenshot({ path: path.join(process.env.RF_PROFILE_SHOTS, `profile-${width}-${theme}.png`), fullPage: true });
                }
                await page.getByText('Saved revision 1', { exact: true }).waitFor({ timeout: 3000 });
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                const initialAxe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
                assert.deepEqual(initialAxe.violations.map(item => item.id), []);
                await page.locator('.profile-outline li button').nth(1).focus();
                await page.keyboard.press('Enter');
                assert.ok(await page.getByLabel('Professional entry 2', { exact: true }).evaluate(el => el === document.activeElement));
                const first = page.getByLabel('Professional entry 1', { exact: true });
                await first.fill('Edited private experience — München.');
                await page.getByText('Unsaved changes', { exact: true }).waitFor();
                const dismiss = dialog => dialog.dismiss(); page.on('dialog', dismiss);
                await page.getByRole('link', { name: 'Open resume drafts', exact: true }).click();
                await page.getByRole('button', { name: 'Sign out', exact: true }).click();
                assert.equal(await first.inputValue(), 'Edited private experience — München.');
                page.off('dialog', dismiss);
                await page.getByRole('button', { name: 'Add professional entry', exact: true }).click();
                const added = page.getByLabel('Professional entry 3', { exact: true });
                await added.waitFor(); assert.ok(await added.evaluate(el => el === document.activeElement));
                await added.fill('An added achievement.');
                await page.getByRole('button', { name: 'Move up entry 3', exact: true }).click();
                assert.equal(await page.getByLabel('Professional entry 2', { exact: true }).inputValue(), 'An added achievement.');
                await page.getByRole('button', { name: 'Remove entry 2', exact: true }).click();
                assert.ok(await page.getByLabel('Professional entry 2', { exact: true }).evaluate(el => el === document.activeElement));
                await page.getByRole('button', { name: 'Save private profile', exact: true }).click();
                await page.getByText('Saving…', { exact: true }).waitFor();
                assert.ok(await first.isDisabled());
                await page.getByRole('link', { name: 'Open resume drafts', exact: true }).click();
                assert.equal(attempts, 1);
                releaseSave();
                await page.getByText('Saved revision 2', { exact: true }).waitFor();
                assert.ok(await page.getByRole('button', { name: 'Save private profile', exact: true }).isDisabled());
                await first.fill('Keep this wording through the conflict.');
                await page.getByRole('button', { name: 'Save private profile', exact: true }).click();
                await page.getByRole('heading', { name: 'Profile was not saved', exact: true }).waitFor();
                assert.equal(await first.inputValue(), 'Keep this wording through the conflict.');
                assert.ok(await page.getByRole('button', { name: 'Save private profile', exact: true }).isDisabled());
                page.once('dialog', dialog => dialog.accept());
                await page.getByRole('link', { name: 'Reload saved profile', exact: true }).click();
                await page.waitForFunction(() => document.querySelector('textarea')?.value === 'Other session saved wording.');
                await page.getByText('Saved revision 3', { exact: true }).waitFor();
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
                assert.deepEqual(axe.violations.map(item => item.id), []);
                await first.fill('Text rejected by validation.');
                await page.getByRole('button', { name: 'Save private profile', exact: true }).click();
                await page.getByRole('link', { name: 'Review this professional entry.', exact: true }).waitFor();
                assert.equal(await first.getAttribute('aria-invalid'), 'true');
                await page.waitForFunction(() => document.querySelector('.profile-errors') === document.activeElement, undefined, { timeout: 2000 });
                assert.equal(await first.inputValue(), 'Text rejected by validation.');
                await page.getByRole('link', { name: 'Review this professional entry.', exact: true }).focus();
                await page.keyboard.press('Enter');
                assert.ok(await first.evaluate(el => el === document.activeElement));
                await page.getByRole('button', { name: 'Add professional entry', exact: true }).click();
                assert.equal(await first.getAttribute('aria-invalid'), 'false');
                page.once('dialog', dialog => dialog.accept());
                await page.goto(base + fixture + '?empty=1');
                await page.getByRole('heading', { name: 'Start with one professional entry', exact: true }).waitFor();
                await page.getByRole('button', { name: 'Add professional entry', exact: true }).click();
                await page.getByLabel('Professional entry 1', { exact: true }).fill('First entry');
                await page.getByRole('button', { name: 'Remove entry 1', exact: true }).click();
                assert.ok(await page.getByRole('button', { name: 'Add professional entry', exact: true }).evaluate(el => el === document.activeElement));
                if (width === 1280 && theme === 'light') {
                    await page.goto(base + fixture + '?limit=1');
                    await page.getByText('100 of 100 professional entries', { exact: true }).waitFor();
                    assert.ok(await page.getByRole('button', { name: 'Add professional entry', exact: true }).isDisabled());
                    await page.getByRole('button', { name: 'Remove entry 100', exact: true }).click();
                    assert.ok(await page.getByRole('button', { name: 'Add professional entry', exact: true }).isEnabled());
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                }
                assert.deepEqual(errors, []);
                console.log(`PASS private profile ${engine} ${width}px ${theme}: save, conflict, validation, navigation, focus, empty state and axe`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
