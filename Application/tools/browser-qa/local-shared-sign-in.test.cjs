const { chromium } = require('playwright');
const assert = require('node:assert/strict');

let stage = 'synthetic account and browser startup';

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
        stage = 'shared sign-in';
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
        stage = 'dashboard entry and empty state';
        const openForge = page.getByRole('link', { name: /Open ProjectForge/ });
        await openForge.waitFor();
        assert.equal(await openForge.getAttribute('href'), forge);
        assert.equal(await openForge.getAttribute('target'), '_blank');
        await page.getByText('No active applications yet. Track an opportunity to get started.').waitFor();
        const outcomes = page.getByRole('region', { name: 'Application outcomes' });
        await outcomes.getByText('No submitted or response-stage applications yet.').waitFor();
        await outcomes.getByText('—', { exact: true }).waitFor();
        stage = 'create application and save follow-up';
        await page.getByRole('link', { name: 'Track an application', exact: true }).click();
        await page.getByRole('heading', { name: 'Applications', exact: true }).waitFor();
        await page.getByRole('link', { name: 'Add an opportunity', exact: true }).first().click();
        await page.getByLabel('Company', { exact: true }).fill('Synthetic dashboard company');
        await page.getByLabel('Opportunity or role', { exact: true }).fill('Developer');
        await page.getByRole('button', { name: 'Create application', exact: true }).click();
        await page.waitForURL(/\/applications\/[a-f0-9-]+\/details$/);
        await page.getByRole('heading', { name: 'Application details', exact: true }).waitFor();
        const detailUrl = page.url();
        assert.equal(await page.getByRole('navigation', { name: 'Workspace', exact: true }).filter({ visible: true }).getByRole('link', { name: 'Applications', exact: true }).getAttribute('aria-current'), 'page');
        await page.getByLabel('Next action (optional)').fill('Check application status');
        await page.getByLabel('Follow-up date (optional)').fill('2030-01-02');
        await page.getByLabel('Follow-up timezone').fill('Europe/Berlin');
        await page.getByRole('button', { name: 'Save application details', exact: true }).click();
        await page.getByText('Application details saved.', { exact: true }).waitFor();
        stage = 'saved dashboard summary';
        await page.goto(core + '/workspace');
        await page.getByRole('link', { name: 'Synthetic dashboard company · Developer', exact: true }).waitFor();
        await page.getByText('Check application status', { exact: true }).waitFor();
        await page.getByText('2030-01-02', { exact: true }).waitFor();
        const followupCount = page.locator('.workspace-application-summary').getByRole('link', { name: /Follow-ups/ });
        assert.equal(await followupCount.locator('strong').innerText(), '1');
        stage = 'application follow-up tracking view';
        await followupCount.click();
        await page.waitForURL(/\/workspace\/applications\?.*view=followups/);
        const record = page.getByRole('list', { name: 'Follow-ups on this page' }).getByRole('listitem');
        await record.getByRole('link', { name: 'Synthetic dashboard company · Developer' }).waitFor();
        await record.getByText('Preparing', { exact: true }).waitFor();
        await record.getByText('Check application status', { exact: true }).waitFor();
        await record.getByText('2030-01-02', { exact: true }).waitFor();
        assert.equal(await page.getByRole('navigation', { name: 'Application views' }).getByRole('link', { name: 'Follow-ups' }).getAttribute('aria-current'), 'page');
        const accessibleRow = await record.ariaSnapshot();
        assert.match(accessibleRow, /Status/);
        assert.match(accessibleRow, /Resume/);
        assert.match(accessibleRow, /Next action & follow-up/);
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            await page.setViewportSize(viewport);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
        await page.getByRole('searchbox', { name: 'Search' }).fill('No such synthetic company');
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await page.getByRole('heading', { name: 'No matching follow-ups.' }).waitFor();
        await page.getByRole('link', { name: 'Reset filters', exact: true }).first().click();
        await record.getByRole('link', { name: 'Synthetic dashboard company · Developer' }).waitFor();
        await record.getByRole('link', { name: 'Progress and history' }).click();
        await page.getByRole('heading', { name: 'Application progress', exact: true }).waitFor();
        assert.ok(await page.getByRole('button', { name: 'Record progress event' }).isDisabled());
        await page.goto(core + '/workspace');
        await page.getByRole('heading', { name: 'Your workspace', exact: true }).waitFor();
        stage = 'responsive dashboard and saved detail link';
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            await page.setViewportSize(viewport);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        }
        await page.getByRole('link', { name: 'Synthetic dashboard company · Developer', exact: true }).click();
        await page.waitForURL(detailUrl);
        await page.getByLabel('Next action (optional)').waitFor();
        assert.equal(await page.getByLabel('Next action (optional)').inputValue(), 'Check application status');
        console.log('PASS: real Core application creation, follow-up save, dashboard summary, responsive layouts and return to saved details');
        stage = 'current stage outcome dashboard';
        const progressUrl = detailUrl.replace(/\/details$/, '/progress');
        for (const [status, responseRate] of [['submitted', '0%'], ['interview', '100%']]) {
            await page.goto(progressUrl);
            await page.getByLabel('New status').selectOption(status);
            await page.getByRole('checkbox', { name: /I confirm this manual progress event/ }).check();
            await page.getByRole('button', { name: 'Record progress event' }).click();
            await page.getByText('Current status:', { exact: false }).getByText(status[0].toUpperCase() + status.slice(1), { exact: true }).waitFor();
            await page.goto(core + '/workspace');
            await outcomes.getByText(responseRate, { exact: true }).waitFor();
            const link = outcomes.getByRole('link', { name: status[0].toUpperCase() + status.slice(1), exact: true });
            assert.equal(await link.getAttribute('href'), '/workspace/applications?status=' + status + '&scope=all');
            assert.equal(await link.locator('xpath=../../dd').innerText(), '1');
            for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
                await page.setViewportSize(viewport);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            }
        }
        console.log('PASS: real Core stage change, current outcome counts, response rate, drill-down links and responsive dashboard');
        stage = 'keyboard reminder completion and preserved outcome analytics';
        const pending = page.getByRole('link', { name: 'Open pending reminders', exact: true });
        await pending.focus(); await page.keyboard.press('Enter');
        await page.getByRole('heading', { name: 'Follow-up reminders', exact: true }).waitFor();
        const reminderRow = page.getByRole('list', { name: 'Reminders on this page' }).getByRole('listitem');
        await reminderRow.getByText('Upcoming', { exact: true }).waitFor();
        const openDetails = reminderRow.getByRole('link', { name: 'Edit details and follow-up', exact: true });
        await openDetails.focus(); await page.keyboard.press('Enter');
        await page.waitForURL(detailUrl);
        const complete = page.getByRole('button', { name: 'Mark follow-up complete', exact: true });
        await complete.waitFor(); assert.ok(await complete.isDisabled());
        const confirm = page.getByRole('checkbox', { name: 'I confirm completing this follow-up.' });
        await confirm.focus(); await page.keyboard.press('Space'); assert.ok(await confirm.isChecked());
        await complete.focus(); assert.ok(await complete.evaluate(el => el === document.activeElement));
        await page.keyboard.press('Enter');
        await page.getByText('Follow-up completed · 2030-01-02 · Europe/Berlin', { exact: true }).waitFor();
        await page.reload();
        await page.getByText('Follow-up completed · 2030-01-02 · Europe/Berlin', { exact: true }).waitFor();
        assert.equal(await page.getByLabel('Next action (optional)').inputValue(), 'Check application status');
        assert.equal(await page.getByLabel('Follow-up date (optional)').inputValue(), '2030-01-02');
        await page.goto(core + '/workspace');
        const storedAction = page.getByRole('list', { name: 'Next actions' }).getByRole('listitem');
        await storedAction.getByText('Follow-up completed', { exact: true }).waitFor();
        await storedAction.getByText('Check application status', { exact: true }).waitFor();
        await outcomes.getByText('100%', { exact: true }).waitFor();
        assert.equal(await outcomes.getByRole('link', { name: 'Interview', exact: true }).locator('xpath=../../dd').innerText(), '1');
        assert.equal(await followupCount.locator('strong').innerText(), '1');
        await page.getByRole('link', { name: 'Open pending reminders', exact: true }).click();
        await page.getByRole('heading', { name: 'No matching reminders.', exact: true }).waitFor();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        console.log('PASS: real keyboard reminder consent/completion, persistence, pending exclusion, unchanged analytics and recorded action');
        stage = 'anonymous Forge denial';
        await context.close();
        const anonymous = await browser.newContext();
        assert.equal((await anonymous.request.get(forge + '/identity/session')).status(), 401);
        const privateReminder = await anonymous.request.get(core + '/workspace/applications?view=reminders', { maxRedirects: 0 });
        assert.equal(privateReminder.status(), 302);
        assert.match(privateReminder.headers().location, /\/login$/);
        await anonymous.close();
        console.log('PASS: real loopback Core login, ProjectForge callback, authenticated workspaces and anonymous denial');
    } finally {
        await browser.close();
    }
})().catch(error => {
    // Never print Playwright traces with login input values or OAuth codes.
    console.error('Local shared sign-in browser verification failed:', stage, error.name);
    process.exitCode = 1;
});
