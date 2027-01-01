const assert = require('node:assert/strict');
const { pathToFileURL } = require('node:url');
const path = require('node:path');
const { chromium } = require(path.resolve(__dirname, '../../../tools/browser-qa/node_modules/playwright'));

const root = path.resolve(__dirname, '../..');
const repositoryId = '11111111-1111-4111-8111-111111111111';
const revision = 'a'.repeat(40);
const endpoint = `/workspace/repositories/${repositoryId}`;
const issue = (number, state, priority, assigneeId = null) => ({
    id: `${number.toString().padStart(8, '0')}-1111-4111-8111-111111111111`,
    repositoryId, number, title: `Review ${number}`, body: `Notes ${number}`,
    state, priority, assigneeId, dueDate: null, dueTimezone: null, version: 1,
});

(async () => {
    const { createServer } = await import(pathToFileURL(path.join(root, 'node_modules/vite/dist/node/index.js')));
    const { default: react } = await import(pathToFileURL(require.resolve('@vitejs/plugin-react', { paths: [root] })));
    const server = await createServer({
        configFile: false, root, plugins: [react()],
        server: { host: '127.0.0.1', port: 0 },
    });
    await server.listen();
    let browser;
    try {
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM });
        const address = server.httpServer.address();
        const base = `http://127.0.0.1:${address.port}`;
        for (const [width, height] of [[1280, 800], [390, 844], [320, 568]]) {
            const page = await browser.newPage({ viewport: { width, height } });
            page.setDefaultTimeout(5000);
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            let records = [issue(1, 'todo', 'normal'), issue(2, 'done', 'high', '22222222-2222-4222-8222-222222222222')];
            const requests = [];
            let loseNextWrite = false;
            let staleNextWrite = false;
            let denyReads = false;
            let denyContent = null;
            let wrongContentPath = false;
            let rejectCursor = false;
            await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'synthetic-token', url: base }]);
            await page.route(`**${endpoint}/**`, async route => {
                const request = route.request();
                const url = new URL(request.url());
                const json = (body, status = 200) => route.fulfill({ status, json: body });
                if (url.pathname.endsWith('/content/refs')) return json({ data: {
                    repositoryId, defaultBranch: 'main', defaultRevision: revision,
                    branches: [{ name: 'main', revision }], tags: [],
                }, nextCursor: null });
                if (url.pathname.endsWith('/content/files')) {
                    const filePath = url.searchParams.get('path');
                    if (denyContent) return json({ error: { code: 'forbidden' } }, denyContent);
                    if (rejectCursor && url.searchParams.has('cursor')) return json({ error: { code: 'stale_cursor' } }, 409);
                    if (wrongContentPath) return json({ data: {
                        repositoryId, revision, path: 'wrong-private.md', kind: 'file',
                        entries: [{ path: 'wrong-private.md', name: 'wrong-private.md', kind: 'file', objectId: 'b'.repeat(40), text: 'WRONG PRIVATE RESPONSE', contentState: 'inline' }]
                    }, nextCursor: null });
                    if (url.searchParams.get('cursor') === 'synthetic-next-page') return json({ data: {
                        repositoryId, revision, path: '', kind: 'directory',
                        entries: [{ path: 'later.md', name: 'later.md', kind: 'file', objectId: 'd'.repeat(40) }],
                    }, nextCursor: null });
                    const file = filePath === 'README.md' || filePath === 'large.md';
                    return json({ data: {
                        repositoryId, revision, path: file ? filePath : '',
                        kind: file ? 'file' : 'directory', entries: [{
                            path: file ? filePath : 'README.md', name: file ? filePath : 'README.md', kind: 'file', objectId: 'b'.repeat(40),
                            ...(file ? { sizeBytes: 80, contentState: 'inline', text: filePath === 'large.md' ? '# line\n'.repeat(2001) : '# Workspace\n<script>window.injected=true</script>\nReadable notes.' } : {}),
                        }, ...(!file ? [{ path: 'large.md', name: 'large.md', kind: 'file', objectId: 'c'.repeat(40) }] : [])],
                    }, nextCursor: file ? null : 'synthetic-next-page' });
                }
                if (url.pathname.endsWith('/content/history') && denyContent) return json({ error: { code: 'forbidden' } }, denyContent);
                if (url.pathname.endsWith('/content/history')) return json({ data: {
                    repositoryId, revision, commits: [{ id: revision, parentIds: [], subject: 'Initial workspace', authoredAt: '2026-12-29T12:00:00Z' }],
                }, nextCursor: null });
                if (url.pathname.endsWith('/issue-assignees')) return json({ data: [], nextCursor: null });
                if (request.method() === 'GET') return denyReads
                    ? json({ error: { code: 'forbidden' } }, 403)
                    : json({ data: records, nextCursor: null });
                const payload = request.postDataJSON();
                requests.push({ method: request.method(), payload, key: request.headers()['idempotency-key'] });
                assert.equal(request.headers()['x-xsrf-token'], 'synthetic-token');
                if (loseNextWrite) { loseNextWrite = false; return route.abort('failed'); }
                if (staleNextWrite) { staleNextWrite = false; return json({ error: { code: 'conflict' } }, 409); }
                const previous = records.find(record => url.pathname.endsWith(record.id));
                const updated = previous
                    ? { ...previous, ...payload, version: previous.version + 1 }
                    : { ...issue(3, 'todo', 'normal'), ...payload };
                delete updated.expectedVersion;
                records = [...records.filter(record => record.id !== updated.id), updated];
                return json({ data: updated }, previous ? 200 : 201);
            });
            await page.goto(`${base}/tests/browser/fixture.html`);
            await page.getByRole('button', { name: 'Issues', exact: true }).focus();
            await page.getByRole('button', { name: 'Issues', exact: true }).press('Enter');
            await page.getByRole('button', { name: 'Review 1', exact: true }).waitFor();
            await page.getByLabel('Filter loaded issues by status').selectOption('done');
            await page.getByRole('button', { name: 'Projects', exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Review 1', exact: true }).count(), 0,
                'the board must honor the same status filter as the issue list');
            assert.equal(await page.getByLabel('Filter loaded issues by status').inputValue(), 'done');
            await page.getByLabel('Filter loaded issues by priority').selectOption('normal');
            assert.equal(await page.locator('.pf-issue-card').count(), 0);
            await page.getByRole('button', { name: 'Clear filters', exact: true }).click();
            assert.equal(await page.locator('.pf-issue-card').count(), 2);
            await page.getByLabel('Filter loaded issues by assignee').selectOption('unassigned');
            assert.equal(await page.locator('.pf-issue-card').count(), 1);
            await page.getByRole('button', { name: 'Clear filters', exact: true }).click();
            const previousAssignee = records[1].assigneeId;
            await page.getByLabel('Filter loaded issues by assignee').selectOption(previousAssignee);
            await page.getByRole('button', { name: 'Review 2', exact: true }).click();
            await page.getByRole('button', { name: 'Edit issue', exact: true }).click();
            await page.getByLabel('Assignee (optional)').selectOption('');
            await page.getByRole('button', { name: 'Save changes', exact: true }).click();
            await page.getByRole('button', { name: 'Back to board', exact: true }).click();
            assert.equal(await page.getByLabel('Filter loaded issues by assignee').inputValue(), previousAssignee,
                'a selected assignee filter must remain visible after the last matching issue is reassigned');
            assert.equal(await page.locator('.pf-issue-card').count(), 0);
            await page.getByRole('button', { name: 'Clear filters', exact: true }).click();
            requests.length = 0;
            await page.getByRole('button', { name: '+ New issue', exact: true }).click();
            await page.getByLabel('Title', { exact: true }).fill('Unsaved workspace issue');
            await page.getByRole('button', { name: 'Issues', exact: true }).click();
            assert.equal(await page.getByLabel('Title', { exact: true }).inputValue(), 'Unsaved workspace issue');
            page.once('dialog', dialog => dialog.dismiss());
            await page.getByRole('button', { name: 'Code', exact: true }).click();
            assert.equal(await page.getByLabel('Title', { exact: true }).inputValue(), 'Unsaved workspace issue');
            page.once('dialog', dialog => dialog.dismiss());
            await page.getByRole('button', { name: 'Cancel', exact: true }).click();
            assert.equal(await page.getByLabel('Title', { exact: true }).inputValue(), 'Unsaved workspace issue');
            await page.getByLabel('Due date (optional)', { exact: true }).fill('2027-01-15');
            await page.getByLabel('Due timezone (IANA)', { exact: true }).fill('');
            await page.getByRole('button', { name: 'Create issue', exact: true }).click();
            assert.equal(requests.length, 0, 'an incomplete due pair must not be sent');
            assert.equal(await page.getByLabel('Due timezone (IANA)', { exact: true }).evaluate(el => el.validity.valueMissing), true);
            await page.getByLabel('Due timezone (IANA)', { exact: true }).fill('Europe/Berlin');
            loseNextWrite = true;
            await page.getByRole('button', { name: 'Create issue', exact: true }).click();
            await page.getByRole('button', { name: 'Retry same request', exact: true }).waitFor();
            await page.getByRole('button', { name: 'Code', exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Retry same request', exact: true }).isVisible(), true);
            const editorUrl = page.url();
            await page.locator('.pf-repository-breadcrumb').getByRole('link', { name: 'Repositories', exact: true }).click();
            assert.equal(page.url(), editorUrl, 'pending writes must survive repository navigation attempts');
            await page.getByLabel('Account and appearance', { exact: true }).click();
            await page.getByRole('button', { name: 'Sign out of ProjectForge', exact: true }).click();
            await page.getByLabel('Account and appearance', { exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Retry same request', exact: true }).isVisible(), true);
            await page.getByRole('button', { name: 'Retry same request', exact: true }).click();
            await page.getByRole('status').filter({ hasText: 'Issue #3 saved.' }).waitFor();
            assert.deepEqual(requests[0], requests[1], 'uncertain writes must retain the exact key and payload');
            assert.equal(requests[1].payload.dueDate, '2027-01-15');
            assert.equal(requests[1].payload.dueTimezone, 'Europe/Berlin');
            await page.getByRole('button', { name: 'Projects', exact: true }).click();
            await page.getByRole('button', { name: 'Back to board', exact: true }).click();
            const created = page.locator('.pf-issue-card').filter({ hasText: 'Unsaved workspace issue' });
            await created.getByLabel('Move to', { exact: false }).selectOption('in_progress');
            await page.locator('.pf-kanban-column').filter({ hasText: 'In progress' })
                .getByRole('button', { name: 'Unsaved workspace issue', exact: true }).waitFor();
            await page.getByRole('button', { name: 'Issues', exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Unsaved workspace issue', exact: true }).count(), 1);
            await page.getByRole('button', { name: 'Unsaved workspace issue', exact: true }).click();
            await page.getByRole('button', { name: 'Edit issue', exact: true }).click();
            assert.equal(await page.getByLabel('Due date (optional)', { exact: true }).inputValue(), '2027-01-15');
            await page.getByLabel('Due date (optional)', { exact: true }).fill('');
            await page.getByRole('button', { name: 'Save changes', exact: true }).click();
            await page.getByRole('button', { name: 'Edit issue', exact: true }).waitFor();
            assert.equal(requests.at(-1).payload.dueDate, null);
            assert.equal(requests.at(-1).payload.dueTimezone, null);
            await page.getByRole('button', { name: 'Edit issue', exact: true }).click();
            await page.getByLabel('Title', { exact: true }).fill('Conflicting change');
            staleNextWrite = true;
            await page.getByRole('button', { name: 'Save changes', exact: true }).click();
            await page.getByLabel('Title', { exact: true }).waitFor({ state: 'detached' });
            assert.equal(await page.getByRole('button', { name: 'Retry same request', exact: true }).count(), 0);
            assert.equal(await page.getByLabel('Title', { exact: true }).count(), 0);
            await page.getByRole('button', { name: 'Code', exact: true }).click();
            await page.getByRole('button', { name: 'README.md', exact: true }).waitFor();
            denyContent = 403;
            await page.getByRole('button', { name: 'Load more', exact: true }).click();
            await page.getByRole('alert').filter({ hasText: 'Access denied.' }).waitFor();
            assert.equal(await page.getByRole('button', { name: 'README.md', exact: true }).count(), 0,
                'a denied page request must remove previously loaded private file names');
            assert.equal(await page.getByLabel('Branch or tag').locator('option', { hasText: 'main' }).count(), 0,
                'a denied content read must clear previously loaded reference names');
            assert.equal(await page.getByLabel('Git revision', { exact: true }).inputValue(), '');
            assert.equal(await page.getByRole('button', { name: 'Load more', exact: true }).count(), 0);
            denyContent = null;
            await page.getByRole('button', { name: 'Refresh', exact: true }).click();
            await page.getByRole('button', { name: 'README.md', exact: true }).waitFor();

            rejectCursor = true;
            await page.getByRole('button', { name: 'Load more', exact: true }).click();
            await page.getByRole('alert').filter({ hasText: 'pagination cursor' }).waitFor();
            assert.equal(await page.getByRole('button', { name: 'Load more', exact: true }).count(), 0);
            rejectCursor = false;
            await page.getByRole('button', { name: 'Retry from first page', exact: true }).click();
            await page.getByRole('button', { name: 'README.md', exact: true }).waitFor();

            wrongContentPath = true;
            await page.getByRole('button', { name: 'README.md', exact: true }).click();
            await page.getByRole('alert').filter({ hasText: 'Unexpected repository response' }).waitFor();
            assert.equal(await page.getByText('WRONG PRIVATE RESPONSE', { exact: true }).count(), 0,
                'mismatched path content must never enter the document view');
            wrongContentPath = false;
            await page.getByRole('button', { name: 'Retry from first page', exact: true }).click();
            await page.getByRole('heading', { name: 'Workspace', exact: true }).waitFor();
            await page.getByRole('navigation', { name: 'File path' }).getByRole('button', { name: 'Root', exact: true }).click();
            await page.getByRole('button', { name: 'README.md', exact: true }).waitFor();
            const filter = page.getByLabel('Filter loaded files', { exact: true });
            await filter.fill('later');
            const status = page.locator('.pf-file-filter-status');
            await status.filter({ hasText: '0 of 2 loaded entries match' }).waitFor();
            assert.match(await status.textContent(), /More entries are available/);
            await page.getByRole('button', { name: 'Load more', exact: true }).click();
            await status.filter({ hasText: '1 of 3 loaded entries match' }).waitFor();
            assert.equal(await page.getByRole('button', { name: 'later.md', exact: true }).count(), 1);
            assert.doesNotMatch(await status.textContent(), /More entries are available/);
            await filter.fill('absent-file');
            await status.filter({ hasText: '0 of 3 loaded entries match' }).waitFor();
            await page.getByRole('button', { name: 'Clear', exact: true }).click();
            assert.equal(await filter.inputValue(), '');
            assert.equal(await filter.evaluate(el => el === document.activeElement), true);
            await status.filter({ hasText: '3 loaded entries' }).waitFor();
            await page.getByRole('button', { name: 'README.md', exact: true }).last().click();
            await page.getByRole('heading', { name: 'Workspace', exact: true }).waitFor();
            assert.equal(await page.evaluate(() => window.injected), undefined);
            await page.getByRole('button', { name: 'Source', exact: true }).click();
            assert.match(await page.locator('.pf-explorer-code').textContent(), /<script>/);
            await page.getByRole('navigation', { name: 'Repository navigation' })
                .getByRole('button', { name: 'Commits', exact: true }).click();
            await page.getByText('Initial workspace', { exact: true }).waitFor();
            await page.getByRole('button', { name: 'Code', exact: true }).click();
            await page.getByRole('heading', { name: 'Workspace', exact: true }).waitFor();
            assert.equal(await page.getByLabel('Git revision', { exact: true }).inputValue(), revision);
            assert.equal(await page.getByRole('navigation', { name: 'File path' })
                .getByRole('button', { name: 'README.md', exact: true }).count(), 1);
            await page.getByRole('navigation', { name: 'File path' }).getByRole('button', { name: 'Root', exact: true }).click();
            await page.getByRole('button', { name: 'large.md', exact: true }).click();
            await page.getByRole('status').filter({ hasText: 'Documents over 2,000 lines' }).waitFor();
            assert.equal(await page.getByRole('button', { name: 'Rendered', exact: true }).isDisabled(), true);
            assert.equal(await page.locator('.pf-explorer-code').textContent(), '# line\n'.repeat(2001));
            denyContent = 401;
            await page.getByRole('navigation', { name: 'Repository navigation' })
                .getByRole('button', { name: 'Commits', exact: true }).click();
            await page.getByRole('alert').filter({ hasText: 'Your session has expired.' }).waitFor();
            assert.equal(await page.getByText('Initial workspace', { exact: true }).count(), 0);
            assert.equal(await page.getByLabel('Git revision', { exact: true }).isDisabled(), true);
            denyContent = null;
            await page.getByRole('button', { name: 'Refresh', exact: true }).click();
            await page.getByText('Initial workspace', { exact: true }).waitFor();
            await page.getByRole('button', { name: 'Code', exact: true }).click();
            await page.getByRole('button', { name: 'README.md', exact: true }).waitFor();
            await page.getByLabel('Account and appearance', { exact: true }).click();
            for (const mode of ['Dark', 'Light']) {
                await page.getByRole('button', { name: mode, exact: true }).click();
                const overflow = await page.evaluate(() => [...document.querySelectorAll('body *')]
                    .filter(element => element.getBoundingClientRect().right > innerWidth + 1)
                    .map(element => `${element.tagName}.${element.className}`));
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true,
                    `Horizontal overflow at ${width}: ${overflow.join(', ')}`);
            }
            await page.getByLabel('Account and appearance', { exact: true }).click();
            await page.getByRole('button', { name: 'Issues', exact: true }).click();
            await page.getByRole('button', { name: 'Review 1', exact: true }).waitFor();
            denyReads = true;
            await page.getByRole('button', { name: 'Refresh', exact: true }).click();
            await page.getByRole('alert').filter({ hasText: 'permission' }).waitFor();
            assert.equal(await page.locator('.pf-issue-card').count(), 0);
            assert.equal(await page.getByRole('button', { name: '+ New issue', exact: true }).count(), 0);
            assert.deepEqual(errors, []);
            denyReads = false;
            await page.goto(`${base}/tests/browser/fixture.html?reader`);
            await page.getByRole('button', { name: 'Projects', exact: true }).click();
            await page.getByRole('button', { name: 'Review 1', exact: true }).waitFor();
            assert.equal(await page.getByRole('button', { name: '+ New issue', exact: true }).count(), 0);
            assert.equal(await page.getByLabel('Move to', { exact: false }).count(), 0);
            await page.getByRole('button', { name: 'Review 1', exact: true }).click();
            assert.equal(await page.getByRole('button', { name: 'Edit issue', exact: true }).count(), 0);
            await page.close();
            console.log(`Runtime Forge workspace ${width}×${height}: PASS`);
        }
    } finally {
        await browser?.close();
        await server.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
