const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const root = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/application-create/';
const id = '11111111-1111-4111-8111-111111111111';
const resumeId = '22222222-2222-4222-8222-222222222222';
const workspace = { accountLabel: 'Fictional QA account', canAdmin: false, forge: { state: 'not_entitled', url: null } };
(async () => {
    // Real client entry components with intercepted requests. No real data or Laravel write.
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [root] })).href);
    const server = await createServer({ root, configFile: path.join(root, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            for (const scoped of [false, true]) for (const failure of ['network', 'http', 'validation']) {
                const context = await browser.newContext({ viewport });
                try {
                    const page = await context.newPage(); const errors = []; page.on('pageerror', e => errors.push(e.message));
                    await context.addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic', url: base }]);
                    const index = scoped ? `/resumes/${resumeId}/submissions` : '/workspace/applications';
                    const target = scoped ? `/resumes/${resumeId}/submission-contexts` : '/applications';
                    const component = scoped ? 'SubmissionContexts' : 'ApplicationIndex';
                    const pageUrl = base + fixture + (scoped ? '?scoped=1' : '');
                    const contexts = { resumeId, title: 'Fictional resume', canCreate: true, items: [], previous: index, next: index + '?page=2' };
                    const applications = { items: [], previous: index, next: index + '?page=2', filters: { q: '', status: 'all', scope: 'all', view: 'all', dueBy: '' }, resumes: { items: [], previous: null, next: null } };
                    const props = { workspace, contexts, applications };
                    const response = (route, component, props, url) => route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component, props, url, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                    let posts = 0, pageReads = 0, checks = 0, operation;
                    await page.route(url => url.pathname === index || url.pathname === target, route => {
                        const req = route.request();
                        const url = new URL(req.url());
                        if (req.method() === 'GET') {
                            assert.equal(url.pathname, index);
                            if (req.headers()['x-inertia']) {
                                pageReads++;
                                const filters = { ...applications.filters, ...Object.fromEntries(['q', 'status', 'scope', 'view', 'dueBy'].filter(key => url.searchParams.has(key)).map(key => [key, url.searchParams.get(key)])) };
                                return response(route, component, { ...props, applications: { ...applications, filters }, errors: {} }, index + url.search);
                            }
                            checks++;
                            return route.fulfill({ status: 302, headers: { location: pageUrl + (scoped ? '&' : '?') + 'recovered=1' }, body: '' });
                        }
                        assert.equal(req.method(), 'POST'); assert.equal(url.pathname, target);
                        assert.equal(req.headers()['x-xsrf-token'], 'synthetic');
                        const data = req.postDataJSON();
                        assert.match(data.operationId, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i);
                        operation ??= data.operationId;
                        assert.deepEqual(data, { operationId: operation, company: posts ? 'Corrected employer' : 'Fictional employer', opportunityTitle: posts ? 'Corrected developer' : 'Developer', ...(scoped ? {} : { resumeId: null }) });
                        posts++;
                        if (failure === 'network') return route.abort('failed');
                        if (failure === 'http') return route.fulfill({ status: 503, body: 'Unavailable' });
                        if (posts === 1) return response(route, component, { ...props, errors: { company: 'Check the company.', opportunityTitle: 'Check the title.', operationId: 'Check the request.' } }, index);
                        const app = { id, resumeId: scoped ? resumeId : null, company: 'Corrected employer', opportunityTitle: 'Corrected developer', version: 1, status: 'preparing', canCapture: true, canTrash: true, opportunityUrl: null, coverLetter: '', nextAction: null, followUpDate: null, followUpTimezone: null, preparation: {}, files: [], events: [], captures: [], filePrevious: null, fileNext: null, eventPrevious: null, eventNext: null };
                        return response(route, scoped ? 'SubmittedMaterials' : 'ApplicationDetails', { workspace, errors: {}, application: app, csrfToken: 'synthetic' }, scoped ? `${target}/${id}` : `/applications/${id}/details`);
                    });
                    await page.goto(pageUrl);
                    const add = page.getByRole('button', { name: scoped ? 'Save opportunity' : 'Create application', exact: true });
                    const company = page.getByLabel('Company', { exact: true });
                    const role = page.getByLabel('Opportunity or role', { exact: true });
                    await add.waitFor(); await company.fill('Fictional employer'); await role.fill('Developer'); await add.click();
                    if (failure === 'validation') {
                        const alert = page.getByRole('alert').filter({ hasText: 'Check the title.' });
                        const companyLink = alert.getByRole('link', { name: 'Check the company.', exact: true });
                        const roleLink = alert.getByRole('link', { name: 'Check the title.', exact: true });
                        await companyLink.waitFor();
                        await page.waitForFunction(() => document.activeElement?.textContent?.includes('Check the title.'));
                        assert.equal(await alert.getByText('Check the request.', { exact: true }).count(), 1);
                        assert.equal(await alert.getByRole('link', { name: 'Check the request.', exact: true }).count(), 0);
                        assert.ok(await alert.getByRole('link', { name: 'Reload saved state', exact: true }).isVisible());
                        assert.ok(await add.isEnabled()); assert.equal(await company.inputValue(), 'Fictional employer'); assert.equal(await role.inputValue(), 'Developer');
                        for (const [field, link] of [[company, companyLink], [role, roleLink]]) {
                            const fieldId = await field.getAttribute('id');
                            assert.ok(fieldId);
                            assert.equal(await field.getAttribute('aria-invalid'), 'true');
                            assert.equal(await field.getAttribute('aria-describedby'), `${fieldId}-error`);
                            assert.equal(await link.getAttribute('href'), `#${fieldId}`);
                            assert.equal(await link.locator('xpath=..').getAttribute('id'), `${fieldId}-error`);
                            await link.press('Enter');
                            assert.ok(await field.evaluate(element => document.activeElement === element));
                        }
                        await company.fill('Corrected employer'); await role.fill('Corrected developer'); await add.click();
                        await page.getByRole('heading', { name: scoped ? 'Record actual material' : 'Application details', exact: true }).waitFor();
                        assert.equal(posts, 2);
                    } else {
                        const heading = page.getByRole('heading', { name: 'Application creation could not be confirmed', exact: true });
                        await heading.waitFor(); await page.waitForFunction(() => document.activeElement?.textContent?.includes('Application creation could not be confirmed'));
                        assert.equal(await company.inputValue(), 'Fictional employer'); assert.ok(await add.isDisabled());
                        assert.equal(await company.getAttribute('aria-invalid'), null); assert.equal(await role.getAttribute('aria-describedby'), null);
                        const more = page.getByRole('link', { name: scoped ? 'More opportunities' : 'More applications', exact: true });
                        await more.click(); await page.waitForURL(/page=2/);
                        await heading.waitFor(); assert.ok(await add.isDisabled()); assert.equal(await company.inputValue(), 'Fictional employer'); assert.equal(pageReads, 1);
                        if (!scoped) {
                            await page.getByRole('searchbox', { name: 'Search' }).fill('Fictional employer');
                            await page.getByLabel('Follow-up due by', { exact: true }).fill('2027-01-15');
                            await page.getByRole('button', { name: 'Apply filters' }).click();
                            await page.waitForURL(/q=Fictional/);
                            assert.equal(new URL(page.url()).searchParams.get('dueBy'), '2027-01-15');
                            await heading.waitFor(); assert.ok(await add.isDisabled());
                            assert.equal(await company.inputValue(), 'Fictional employer'); assert.equal(pageReads, 2);
                            assert.equal(await page.getByLabel('Follow-up due by', { exact: true }).inputValue(), '2027-01-15');
                            await page.getByRole('link', { name: 'Reset filters', exact: true }).first().click();
                            await page.waitForURL(url => !url.searchParams.has('dueBy') && url.pathname === index);
                            assert.equal(await page.getByLabel('Follow-up due by', { exact: true }).inputValue(), '');
                            assert.ok(await add.isDisabled()); assert.equal(pageReads, 3);
                        }
                        await add.locator('xpath=ancestor::form').evaluate(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
                        assert.equal(posts, 1);
                        const check = page.getByRole('link', { name: scoped ? 'Check saved opportunities' : 'Check saved applications', exact: true });
                        assert.equal(await check.getAttribute('href'), index); await check.click();
                        await page.getByRole('link', { name: 'Fictional employer · Developer', exact: true }).waitFor();
                        assert.equal(checks, 1); assert.equal(posts, 1); assert.equal(await company.inputValue(), ''); assert.ok(await add.isEnabled()); assert.equal(await heading.count(), 0);
                    }
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); assert.deepEqual(errors, []);
                    console.log(`PASS ${scoped ? 'resume-scoped' : 'general'} application creation ${failure} ${viewport.width}: exact payload, lock/review, no duplicate`);
                } finally { await context.close(); }
            }
        }
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            const context = await browser.newContext({ viewport });
            try {
                const page = await context.newPage(); const errors = []; page.on('pageerror', e => errors.push(e.message));
                const items = ['overdue', 'today', 'upcoming'].map((state, index) => ({ id: `${id.slice(0, -1)}${index + 2}`, company: `Fictional employer ${index}`, opportunityTitle: 'Developer', status: 'interview', resumeTitle: null, nextAction: 'Follow up', followUpDate: `2030-01-0${index + 1}`, followUpTimezone: 'Europe/Berlin', archived: false, reminderState: state }));
                await page.route('**/workspace/applications?**', route => {
                    const url = new URL(route.request().url());
                    assert.equal(url.searchParams.get('view'), 'reminders'); assert.equal(url.searchParams.get('scope'), 'active');
                    return route.fulfill({ status: 200, headers: { 'content-type': 'application/json', 'x-inertia': 'true', 'vary': 'X-Inertia' }, body: JSON.stringify({ component: 'ApplicationIndex', props: { workspace, errors: {}, applications: { items, previous: null, next: null, filters: { q: '', status: 'all', scope: 'active', view: 'reminders', dueBy: '' }, resumes: { items: [], next: null, previous: null } } }, url: url.pathname + url.search, version: null, rescuedProps: [], flash: {}, rememberedState: {} }) });
                });
                await page.goto(base + fixture);
                await page.getByRole('link', { name: 'Reminders', exact: true }).click();
                await page.getByRole('heading', { name: 'Follow-up reminders', exact: true }).waitFor();
                const rows = page.getByRole('list', { name: 'Reminders on this page' });
                for (const label of ['Overdue', 'Due today', 'Upcoming']) await rows.getByText(label, { exact: true }).waitFor();
                assert.equal(await rows.getByRole('link', { name: 'Edit details and follow-up' }).count(), 3);
                assert.ok(await page.locator('select[name=scope]').isDisabled());
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); assert.deepEqual(errors, []);
                console.log(`PASS Reminders view and date categories ${viewport.width}`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
