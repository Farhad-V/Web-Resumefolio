const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
const root = path.resolve(__dirname, '../../Core'), fixture = '/tests/browser/account-security/';
const target = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const email = 'operations.owner.' + 'x'.repeat(100) + '@example.test';
const workspace = { accountLabel: 'Morgan Taylor', canAdmin: true, forge: { state: 'not_entitled', url: null } };
(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [root] })).href);
    const server = await createServer({ root, configFile: path.join(root, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } }); let browser;
    try {
        await server.listen(); const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        const engine = process.env.RF_SECURITY_ENGINE || 'chromium';
        browser = await ({ chromium, firefox, webkit }[engine]).launch(engine === 'chromium' ? { executablePath: process.env.RF_CHROMIUM || undefined } : {});
        for (const width of [1280, 390, 320]) for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
            try {
                await context.addInitScript(theme => { localStorage.setItem('resumefolio-core-theme', theme); const apply = () => { if (document.documentElement) document.documentElement.dataset.theme = theme; }; apply(); document.addEventListener('DOMContentLoaded', apply, { once: true }); }, theme);
                await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                const page = await context.newPage(), errors = []; page.on('pageerror', e => errors.push(e.message));
                let writes = 0, release;
                const pending = new Promise(resolve => { release = resolve; });
                await page.route('**/admin/accounts/*/*', async route => {
                    writes++; assert.equal(route.request().method(), 'POST');
                    assert.equal(new URL(route.request().url()).pathname, `/admin/accounts/${target}/state`);
                    assert.deepEqual(route.request().postDataJSON(), { expectedVersion: 1, state: 'suspended' });
                    await pending;
                    await route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'AccountAdministration', props: { workspace, accounts: [{ id: target, email, state: 'suspended', isAdmin: false, version: 2, self: false }], page: 1, hasMore: false, errors: {}, status: 'Account authority updated and its sessions revoked.' }, url: '/admin/accounts', version: null }) });
                });
                const open = async () => { await page.goto(base + fixture + '?admin=1'); await page.getByRole('heading', { name: 'Account administration', exact: true }).waitFor(); };
                await open();
                assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                const row = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: email, exact: true }) });
                await row.getByLabel('Account status', { exact: true }).selectOption('suspended');
                await row.getByRole('button', { name: /^(Apply status|Review status change)$/ }).click();
                await page.waitForTimeout(100);
                assert.equal(writes, 0, 'Selecting an administrative change must not send it before review');
                const review = page.getByRole('region', { name: 'Change account status?', exact: true });
                await review.waitFor(); assert.ok(await review.getByRole('button', { name: 'Confirm status change', exact: true }).isDisabled());
                assert.ok((await review.textContent()).includes(email)); assert.ok((await review.textContent()).includes('active → suspended'));
                await review.getByRole('button', { name: 'Cancel', exact: true }).click();
                await page.waitForFunction(() => document.activeElement?.textContent === 'Review status change');
                await row.getByRole('button', { name: 'Review status change', exact: true }).focus(); await page.keyboard.press('Enter');
                assert.ok(await page.getByRole('heading', { name: 'Change account status?', exact: true }).evaluate(el => el === document.activeElement));
                await review.getByRole('checkbox').check();
                const analysis = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze(); assert.deepEqual(analysis.violations.map(item => item.id), []);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (process.env.RF_SECURITY_SHOTS) { fs.mkdirSync(process.env.RF_SECURITY_SHOTS, { recursive: true }); await page.screenshot({ path: path.join(process.env.RF_SECURITY_SHOTS, `admin-${engine}-${width}-${theme}.png`), fullPage: true }); }
                await review.getByRole('button', { name: 'Confirm status change', exact: true }).click();
                await page.getByRole('button', { name: 'Working…', exact: true }).waitFor();
                assert.ok(await review.getByRole('checkbox').isDisabled());
                assert.ok(await page.getByRole('button', { name: 'Review session revocation', exact: true }).evaluateAll(nodes => nodes.length > 0 && nodes.every(node => node.disabled)));
                release(); await page.getByText('Account authority updated and its sessions revoked.', { exact: true }).waitFor(); assert.equal(writes, 1);
                await page.unroute('**/admin/accounts/*/*');
                await open();
                const self = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'morgan@example.test (you)', exact: true }) });
                assert.equal(await self.getByRole('combobox').count(), 0);
                await self.getByRole('button', { name: 'Review session revocation', exact: true }).click();
                await page.getByText('This includes your current sign-in. You will need to sign in again.', { exact: false }).waitFor();
                await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                await row.getByRole('button', { name: 'Assign administrator duty', exact: true }).click();
                await page.getByRole('region', { name: 'Assign administrator duty?', exact: true }).waitFor();
                assert.ok(await page.getByRole('button', { name: 'Confirm administrator change', exact: true }).isDisabled());
                await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                const invited = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'invited@example.test', exact: true }) });
                assert.deepEqual(await invited.getByRole('combobox').locator('option').evaluateAll(nodes => nodes.map(node => node.value)), ['invited', 'disabled']);
                assert.equal(await invited.getByRole('button', { name: 'Assign administrator duty', exact: true }).count(), 0);
                await open();
                // Use explicit synthetic responses for transport states, not as evidence of server authorization.
                const accounts = [
                    { id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', email: 'morgan@example.test', state: 'active', isAdmin: true, version: 1, self: true },
                    { id: target, email, state: 'suspended', isAdmin: false, version: 2, self: false },
                ];
                let refusals = 0;
                const response = errors => ({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true' }, body: JSON.stringify({ component: 'AccountAdministration', props: { workspace, accounts, page: 1, hasMore: false, errors }, url: '/admin/accounts', version: null }) });
                await page.route('**/admin/accounts/*/state', async route => { refusals++; await route.fulfill(response({ expectedVersion: 'This account changed. Review its current status before trying again.' })); });
                await row.getByLabel('Account status', { exact: true }).selectOption('suspended'); await row.getByRole('button', { name: 'Review status change', exact: true }).click();
                await page.getByRole('checkbox').check(); await page.getByRole('button', { name: 'Confirm status change', exact: true }).click();
                await page.getByRole('alert').filter({ hasText: 'This account changed.' }).waitFor();
                await page.waitForFunction(() => document.activeElement?.getAttribute('role') === 'alert');
                assert.ok(await page.getByRole('alert').evaluate(el => el === document.activeElement));
                assert.ok(await page.getByRole('button', { name: 'Confirm status change', exact: true }).isDisabled()); assert.equal(refusals, 1);
                await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                assert.equal(await row.getByLabel('Account status', { exact: true }).inputValue(), 'suspended', 'New props must refresh the selection instead of silently reapplying the old state');
                await page.unroute('**/admin/accounts/*/state'); await open();
                let unknown = 0;
                await page.route('**/admin/accounts/*/state', async route => { unknown++; await route.abort('failed'); });
                await row.getByLabel('Account status', { exact: true }).selectOption('suspended'); await row.getByRole('button', { name: 'Review status change', exact: true }).click();
                await page.getByRole('checkbox').check(); await page.getByRole('button', { name: 'Confirm status change', exact: true }).click();
                const uncertain = page.getByRole('alert').filter({ hasText: 'Could not confirm the outcome.' }); await uncertain.waitFor();
                assert.ok(await page.getByRole('button', { name: 'Confirm status change', exact: true }).isDisabled()); assert.equal(unknown, 1);
                await page.getByRole('button', { name: 'Cancel', exact: true }).click();
                assert.ok(await row.getByLabel('Account status', { exact: true }).isDisabled());
                await page.route('**/admin/accounts?page=1', route => route.fulfill(response({})));
                await page.getByRole('link', { name: 'Reload saved accounts', exact: true }).click();
                await uncertain.waitFor({ state: 'hidden' }); assert.equal(unknown, 1); assert.ok(await row.getByLabel('Account status', { exact: true }).isEnabled());
                await page.unroute('**/admin/accounts/*/state'); await page.unroute('**/admin/accounts?page=1');
                await page.goto(base + fixture + '?admin=1&empty=1'); await page.getByText('No accounts on this page.', { exact: true }).waitFor();
                assert.deepEqual(errors, []);
                console.log(`PASS administration ${engine} ${width}px ${theme}: review, exact payload, cancel/focus, pending lock, stale/error, uncertain/reload, self/invited and empty states`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
