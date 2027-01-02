const { chromium } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { qualityState, Client, pageProps } = require('./quality-http.cjs');
let stage = 'initialize';
(async () => {
    const { state, root, fixture } = qualityState(process.argv[2]);
    assert.equal(fixture.purpose, 'live-administration');
    const admin = fixture.users.find(user => user.role === 'admin'), concurrent = fixture.users.find(user => user.role === 'concurrent-admin'), ordinary = fixture.users.find(user => user.role === 'ordinary');
    assert.ok(admin && concurrent && ordinary);
    const browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
    try {
        const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
        const otherContext = await browser.newContext();
        const page = await context.newPage(), otherPage = await otherContext.newPage(), errors = [];
        page.on('pageerror', error => errors.push(error.message)); otherPage.on('pageerror', error => errors.push(error.message));
        async function login(page, user) {
            await page.goto(state.urls.core + '/login');
            await page.getByLabel('Email address', { exact: true }).fill(user.email); await page.getByLabel('Password', { exact: true }).fill(user.password);
            await page.getByRole('button', { name: 'Sign in', exact: true }).click(); await page.waitForURL('**/two-factor-challenge');
            await page.getByRole('button', { name: 'Use a saved recovery code', exact: true }).click();
            await page.getByLabel('Recovery code', { exact: true }).fill(user.recoveryCode); await page.getByRole('button', { name: 'Verify sign-in', exact: true }).click();
            await page.waitForURL('**/workspace');
        }
        async function client(context) { const client = new Client(state.urls.core); for (const cookie of await context.cookies()) client.cookies.set(cookie.name, cookie.value); return client; }
        stage = 'real two-factor sign-ins'; await login(page, admin); await login(otherPage, concurrent);
        const owner = await client(context), other = await client(otherContext), target = new Client(state.urls.core);
        await target.login(ordinary); assert.equal((await target.request('/admin/accounts')).status, 403);
        const targetPath = `/admin/accounts/${ordinary.id}`;
        async function saved() { const response = await owner.request('/admin/accounts'); assert.equal(response.status, 200); return pageProps(response.text).accounts.find(account => account.id === ordinary.id); }
        await page.goto(state.urls.core + '/admin/accounts');
        const row = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: ordinary.email, exact: true }) });
        const acknowledgment = page.getByRole('checkbox', { name: 'I understand this change revokes all sessions for the selected account.', exact: true });
        async function apply(label, operation) {
            await acknowledgment.check();
            const response = page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === targetPath + '/' + operation);
            await page.getByRole('button', { name: label, exact: true }).click(); await response;
            await page.locator('.security-confirmation').waitFor({ state: 'hidden' });
        }
        stage = 'cancel without mutation'; const initial = await saved(); assert.equal(initial.version, 1);
        await row.getByLabel('Account status', { exact: true }).selectOption('suspended'); await row.getByRole('button', { name: 'Review status change', exact: true }).click();
        assert.ok(await page.getByRole('button', { name: 'Confirm status change', exact: true }).isDisabled());
        await page.getByRole('button', { name: 'Cancel', exact: true }).click(); assert.deepEqual(await saved(), initial); assert.equal((await target.request('/workspace')).status, 200);
        stage = 'real concurrent version refusal';
        await row.getByRole('button', { name: 'Review status change', exact: true }).click();
        const concurrentWrite = await other.request(targetPath + '/state', 'POST', { expectedVersion: 1, state: 'suspended' }); assert.ok([302, 303].includes(concurrentWrite.status));
        await acknowledgment.check(); await page.getByRole('button', { name: 'Confirm status change', exact: true }).click();
        await page.getByText('This account changed. Review its current status before trying again.', { exact: true }).waitFor();
        await page.waitForFunction(() => document.activeElement?.getAttribute('role') === 'alert');
        await page.getByRole('button', { name: 'Working…', exact: true }).waitFor({ state: 'hidden' });
        assert.ok(await page.getByRole('button', { name: 'Confirm status change', exact: true }).isDisabled()); assert.equal((await saved()).version, 2);
        assert.ok([302, 401].includes((await target.request('/workspace')).status));
        stage = 'explicit reload and reviewed activation';
        await page.getByRole('link', { name: 'Reload saved accounts', exact: true }).click(); await page.locator('.security-confirmation').waitFor({ state: 'hidden' });
        assert.equal(await row.getByLabel('Account status', { exact: true }).inputValue(), 'suspended');
        await row.getByLabel('Account status', { exact: true }).selectOption('active'); await row.getByRole('button', { name: 'Review status change', exact: true }).click(); await apply('Confirm status change', 'state');
        assert.equal((await saved()).version, 3); assert.equal((await saved()).state, 'active');
        await target.login(ordinary); assert.equal((await target.request('/workspace')).status, 200);
        stage = 'reviewed administrator assignment';
        await row.getByRole('button', { name: 'Assign administrator duty', exact: true }).click(); await apply('Confirm administrator change', 'administrator');
        assert.equal((await saved()).isAdmin, true); assert.equal((await saved()).version, 4); assert.ok([302, 401].includes((await target.request('/workspace')).status));
        const unverified = new Client(state.urls.core); await unverified.request('/login');
        const signIn = await unverified.request('/login', 'POST', { email: ordinary.email, password: ordinary.password });
        assert.equal(signIn.status, 302); assert.ok(signIn.location.endsWith('/security/two-factor'));
        assert.notEqual((await unverified.request('/admin/accounts')).status, 200);
        stage = 'reviewed administrator removal';
        await row.getByRole('button', { name: 'Remove administrator duty', exact: true }).click(); await apply('Confirm administrator change', 'administrator');
        assert.equal((await saved()).isAdmin, false); assert.equal((await saved()).version, 5);
        await target.login(ordinary);
        stage = 'reviewed target session revocation';
        await row.getByRole('button', { name: 'Review session revocation', exact: true }).click(); await apply('Confirm session revocation', 'revoke_sessions');
        assert.equal((await saved()).version, 6); assert.ok([302, 401].includes((await target.request('/workspace')).status));
        assert.equal((await other.request('/admin/accounts')).status, 200);
        const analysis = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze(); assert.deepEqual(analysis.violations.map(item => item.id), []);
        stage = 'reviewed current-session revocation';
        const self = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: admin.email + ' (you)', exact: true }) });
        assert.equal(await self.getByRole('combobox').count(), 0);
        await self.getByRole('button', { name: 'Review session revocation', exact: true }).click(); await acknowledgment.check();
        await page.getByRole('button', { name: 'Confirm session revocation', exact: true }).click();
        await page.waitForURL('**/login'); await page.getByText('Your account sessions were revoked. Sign in again.', {exact:true}).waitFor();
        assert.ok([302, 401].includes((await owner.request('/workspace')).status));
        assert.ok([302, 401, 403].includes((await owner.request('/admin/accounts')).status)); assert.deepEqual(errors, []);
        const result = { run: state.run, revision: state.activeRevision || state.revision, images: state.images, mockedRequests: false, realBrowserAndLaravelMySql: true,
            checks: ['two real password plus one-use recovery-code sign-ins', 'ordinary admin access denied', 'cancel leaves saved version and session intact', 'real concurrent status change', 'stale version refused without automatic retry', 'focused error and explicit reload', 'reviewed reactivation', 'reviewed administrator assignment and removal', 'mandatory second-factor setup for newly assigned administrator', 'actual target sessions revoked', 'other administrator remains signed in', 'reviewed self-revocation ends current sign-in'],
            automatedAccessibilityViolations: analysis.violations.length, incompleteAccessibilityRules: analysis.incomplete.map(item => item.id), passed: true };
        fs.writeFileSync(path.join(root, 'live-administration-result.json'), JSON.stringify(result, null, 2)); console.log(JSON.stringify(result, null, 2));
    } finally { await browser.close(); }
})().catch(error => { console.error(`Live administration failed at ${stage}: ${error.name}: ${error.message}`); process.exitCode = 1; });
