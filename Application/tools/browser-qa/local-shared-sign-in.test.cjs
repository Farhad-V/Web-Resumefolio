const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    assert.equal(process.env.GITHUB_ACTIONS, 'true', 'CI-only synthetic account');
    const email = process.env.RF_LOCAL_QA_EMAIL;
    const password = process.env.RF_LOCAL_QA_PASSWORD;
    assert.ok(email && password);
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext();
        const page = await context.newPage();
        const core = 'http://127.0.0.1:8180';
        const forge = 'http://127.0.0.1:8181';
        await page.goto(forge);
        await page.getByRole('link', { name: 'Continue with Core' }).click();
        await page.waitForURL(core + '/login');
        await page.getByLabel('Email address').fill(email);
        await page.getByLabel('Password', { exact: true }).fill(password);
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(forge + '/workspace', { timeout: 30000 });
        await page.getByRole('heading', { name: 'Repositories', exact: true }).waitFor();
        assert.equal((await page.request.get(forge + '/identity/session')).status(), 200);
        await page.goto(core + '/workspace');
        await page.getByRole('heading', { name: 'Your workspace', exact: true }).waitFor();
        await page.getByRole('link', { name: 'Review ProjectForge access' }).waitFor();
        await context.close();
        const anonymous = await browser.newContext();
        assert.equal((await anonymous.request.get(forge + '/identity/session')).status(), 401);
        await anonymous.close();
        console.log('PASS: real loopback Core login, ProjectForge callback, authenticated workspaces and anonymous denial');
    } finally {
        await browser.close();
    }
})().catch(error => {
    // Never print Playwright traces with login input values or OAuth codes.
    console.error('Local shared sign-in browser verification failed:', error.name);
    process.exitCode = 1;
});
