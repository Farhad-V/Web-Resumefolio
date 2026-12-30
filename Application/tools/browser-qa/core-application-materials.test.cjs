const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const coreRoot = path.resolve(__dirname, '../../Core');
const fixture = '/tests/browser/application-materials/';
const appId = '11111111-1111-4111-8111-111111111111';
const resumeId = '22222222-2222-4222-8222-222222222222';
const fileId = '33333333-3333-4333-8333-333333333333';
const eventId = '44444444-4444-4444-8444-444444444444';
const capturePath = `/resumes/${resumeId}/submission-contexts/${appId}`;
(async () => {
    // Real client components and request payloads, with synthetic controlled responses. Never writes to Laravel.
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [coreRoot] })).href);
    const server = await createServer({ root: coreRoot, configFile: path.join(coreRoot, fixture, 'vite.config.mjs'), server: { host: '127.0.0.1', port: 0 } });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            const context = await browser.newContext({ viewport, timezoneId: 'Europe/Berlin' });
            try {
                const page = await context.newPage();
                const errors = []; page.on('pageerror', e => errors.push(e.message));
                let reviews = 0;
                await page.route('**/submission-contexts/**', async route => {
                    const req = route.request();
                    assert.equal(req.method(), 'POST');
                    assert.equal(new URL(req.url()).pathname, capturePath + '/review');
                    assert.equal(req.headers()['x-csrf-token'], 'synthetic');
                    assert.deepEqual(req.postDataJSON(), { locale: 'en', resumeMode: 'uploaded', resumeArtifactId: fileId, coverLetterKind: 'none', supportingArtifactIds: [], submittedAt: '2026-12-30T13:00:00+01:00', submittedTimezone: 'Europe/Berlin', channel: reviews ? 'portal' : 'email', expectedVersion: 3 });
                    reviews++;
                    await route.fulfill({ json: { review: { captureReview: 'synthetic-review-token', files: [{ id: fileId, name: 'Fictional resume.pdf', sha256: 'a'.repeat(64) }] } } });
                });
                await page.goto(base + fixture);
                await page.getByRole('heading', { name: 'Record actual material', exact: true }).waitFor();
                await page.getByLabel('Exact resume PDF').selectOption(fileId);
                await page.getByLabel('Cover letter').selectOption('none');
                await page.getByLabel('Submission time with UTC offset').fill('2026-12-30T13:00:00+01:00');
                await page.getByLabel('Channel').selectOption('email');
                const review = page.getByRole('button', { name: 'Review exact material', exact: true });
                await review.click();
                const heading = page.getByRole('heading', { name: 'Confirm actual material', exact: true });
                await heading.waitFor();
                await page.waitForFunction(() => document.activeElement?.id === 'confirm-capture');
                const confirm = page.getByRole('checkbox', { name: 'I confirm these are the exact materials I actually sent for this opportunity.' });
                const record = page.getByRole('button', { name: 'Record confirmed material' });
                assert.ok(await record.isDisabled());
                await confirm.check();
                assert.ok(await record.isEnabled());
                await page.getByLabel('Channel').selectOption('portal');
                await heading.waitFor({ state: 'hidden' });
                await review.click();
                await heading.waitFor();
                await page.waitForFunction(() => document.activeElement?.id === 'confirm-capture');
                assert.ok(await heading.evaluate(el => el.getBoundingClientRect().top >= 0 && el.getBoundingClientRect().top < innerHeight / 2));
                assert.ok(await record.isDisabled());
                assert.equal(reviews, 2);
                if (process.env.RF_MATERIAL_SHOTS) await page.screenshot({ path: path.join(process.env.RF_MATERIAL_SHOTS, `material-review-${viewport.width}.png`) });
                for (const mode of ['Light', 'Dark']) {
                    await page.getByRole('button', { name: mode, exact: true }).click();
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                }
                await page.goto(base + fixture + '?archived=1');
                await page.getByText('This application is archived. Preparation is read-only; preserved records remain available.').waitFor();
                assert.equal(await review.count(), 0);
                assert.equal(await page.getByRole('link', { name: /Record 1/ }).getAttribute('href'), capturePath + `/events/${eventId}`);
                await page.goto(base + fixture + '?event=1');
                await page.getByRole('heading', { name: 'Actual submission 1', exact: true }).waitFor();
                assert.equal(await page.getByRole('link', { name: 'Fictional resume.pdf' }).getAttribute('href'), capturePath + `/events/${eventId}/files/${fileId}?download=1`);
                await page.getByText('You explicitly recorded that no cover letter was sent.').waitFor();
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                assert.deepEqual(errors, []);
                console.log(`PASS Core material review focus, request, confirmation invalidation, archived and exact history links ${viewport.width}x${viewport.height}`);
            } finally { await context.close(); }
        }
    } finally { if (browser) await browser.close(); await server.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
