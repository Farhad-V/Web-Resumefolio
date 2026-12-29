const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
const root = path.resolve(__dirname, '../../Core'), fixture = '/tests/browser/account-security/';
(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [root] })).href);
    const server = await createServer({ root, configFile: path.join(root, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } }); let browser;
    try {
        await server.listen(); const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        const engine = process.env.RF_SECURITY_ENGINE || 'chromium'; browser = await ({ chromium, firefox, webkit }[engine]).launch(engine === 'chromium' ? { executablePath: process.env.RF_CHROMIUM || undefined } : {});
        for (const width of [1280, 390, 320]) for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
            try {
                await context.addInitScript(theme => { const apply = () => { if (document.documentElement) document.documentElement.dataset.theme = theme; }; apply(); document.addEventListener('DOMContentLoaded', apply, { once: true }); }, theme);
                await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                const page = await context.newPage(), errors = []; page.on('pageerror', e => errors.push(e.message));
                let writes = 0, release; const pending = new Promise(resolve => { release = resolve; });
                await page.route('**/account/sessions/**', async route => {
                    writes++; assert.equal(route.request().method(), 'POST'); assert.equal(new URL(route.request().url()).pathname, `/account/sessions/${'b'.repeat(64)}/revoke`); assert.deepEqual(route.request().postDataJSON(), {}); await pending;
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'PrivateAccount', props: { workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } }, account: { email: 'morgan@example.test', state: 'active' }, sessions: [{ digest: 'a'.repeat(64), current: true, lastSeen: 1800000000 }], errors: {}, status: 'The selected session was revoked.' }, url: '/account', version: null }) });
                });
                await page.goto(base + fixture); await page.getByRole('heading', { name: 'Your account and sessions', exact: true }).waitFor();
                if (process.env.RF_SECURITY_SHOTS) { fs.mkdirSync(process.env.RF_SECURITY_SHOTS, { recursive: true }); await page.screenshot({ path: path.join(process.env.RF_SECURITY_SHOTS, `account-${width}-${theme}.png`), fullPage: true }); }
                await page.getByRole('button', { name: 'Revoke session', exact: true }).click();
                const ack = page.getByRole('checkbox', { name: 'I understand the selected sign-in access will be revoked.', exact: true });
                assert.equal(writes, 0); assert.ok(await page.getByRole('button', { name: 'Confirm revocation', exact: true }).isDisabled());
                await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                await page.waitForFunction(() => document.activeElement?.textContent === 'Revoke session');
                await page.getByRole('button', { name: 'Revoke session', exact: true }).click(); await ack.check(); await page.getByRole('button', { name: 'Confirm revocation', exact: true }).click();
                await page.getByRole('button', { name: 'Working…', exact: true }).waitFor(); assert.ok(await ack.isDisabled()); release();
                await page.getByText('The selected session was revoked.', { exact: true }).waitFor(); assert.equal(writes, 1);
                const analysis = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze(); assert.deepEqual(analysis.violations.map(item => item.id), []);
                await page.goto(base + fixture + '?factor=enabled'); let rotations = 0;
                await page.route('**/user/two-factor-recovery-codes', async route => {
                    rotations++; assert.equal(route.request().method(), 'POST'); assert.equal(route.request().headers()['x-xsrf-token'], 'synthetic');
                    await route.fulfill(rotations === 1 ? { status: 423, body: '{}' } : { status: 200, contentType: 'application/json', body: JSON.stringify({ recovery_codes: ['synthetic-one-use-1', 'synthetic-one-use-2'] }) });
                });
                await page.getByRole('button', { name: 'Generate new recovery codes', exact: true }).click(); assert.equal(rotations, 0);
                await page.getByRole('checkbox', { name: 'I understand the effect of this security change.', exact: true }).check(); await page.getByRole('button', { name: 'Confirm new recovery codes', exact: true }).click();
                await page.getByText('Confirm your password again before continuing.', { exact: true }).waitFor(); assert.equal(rotations, 1);
                await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                await page.getByRole('button', { name: 'Disable two-factor authentication', exact: true }).click(); assert.ok(await page.getByRole('button', { name: 'Confirm disabling authenticator', exact: true }).isDisabled()); await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                await page.getByRole('button', { name: 'Generate new recovery codes', exact: true }).click(); await page.getByRole('checkbox', { name: 'I understand the effect of this security change.', exact: true }).check(); await page.getByRole('button', { name: 'Confirm new recovery codes', exact: true }).click();
                await page.getByRole('heading', { name: 'Save your recovery codes', exact: true }).waitFor(); assert.equal(await page.getByRole('list', { name: 'One-use recovery codes' }).locator('li').count(), 2);
                assert.ok(!await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]).includes('synthetic-one-use')));
                await page.goto(base + fixture + '?factor=enabled&mandatory=1'); assert.equal(await page.getByRole('button', { name: 'Disable two-factor authentication', exact: true }).count(), 0);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); assert.deepEqual(errors, []);
                console.log(`PASS account/security ${engine} ${width}px ${theme}: deliberate revocation, cancel/focus, recovery-code confirmation, password gate and mandatory policy`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
