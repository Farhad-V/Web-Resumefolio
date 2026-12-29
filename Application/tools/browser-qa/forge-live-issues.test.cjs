const { chromium } = require('playwright');
const assert = require('node:assert/strict');

let stage = 'synthetic fixture validation';

(async () => {
    assert.equal(process.env.GITHUB_ACTIONS, 'true', 'CI-only synthetic account');
    assert.equal(process.env.RUNNER_ENVIRONMENT, 'github-hosted');
    const email = process.env.RF_LOCAL_QA_EMAIL;
    const password = process.env.RF_LOCAL_QA_PASSWORD;
    assert.ok(/^local-browser-[a-f0-9]{32}@example\.test$/.test(email) && password);
    const fixture = JSON.parse(process.env.RF_FORGE_QA_REPOSITORIES);
    for (const key of ['owner', 'reader', 'hidden', 'readerIssue', 'actor']) {
        assert.match(fixture[key], /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/);
    }
    const core = 'http://127.0.0.1:8180';
    const forge = 'http://127.0.0.1:8181';
    const title = 'Synthetic live issue';
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.name));

        function column(label) {
            return page.locator('.pf-kanban-column').filter({ has: page.getByRole('heading', { name: new RegExp('^' + label) }) });
        }
        async function persisted(repository) {
            const response = await page.request.get(forge + '/workspace/repositories/' + repository + '/issues', {
                headers: { Accept: 'application/json' },
            });
            assert.equal(response.status(), 200);
            return (await response.json()).data;
        }
        async function patch(repository, issue, body) {
            // Use the real browser CSRF token and authenticated session; no mocked routes.
            return page.evaluate(async ({ repository, issue, body }) => {
                const cookie = document.cookie.split(';').map(value => value.trim()).find(value => value.startsWith('XSRF-TOKEN='));
                if (!cookie) throw new Error('CSRF token unavailable');
                const response = await fetch('/workspace/repositories/' + repository + '/issues/' + issue, {
                    method: 'PATCH', credentials: 'same-origin', redirect: 'error',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)),
                        'Idempotency-Key': crypto.randomUUID(),
                    },
                    body: JSON.stringify(body),
                });
                return response.status;
            }, { repository, issue, body });
        }

        stage = 'real shared sign-in and repository grants';
        await page.goto(forge);
        await page.getByRole('link', { name: 'Continue with Core' }).click();
        await page.waitForURL(core + '/login');
        await page.getByLabel('Email address').fill(email);
        await page.getByLabel('Password', { exact: true }).fill(password);
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(forge + '/workspace', { timeout: 30000 });
        await page.getByRole('link', { name: 'Synthetic owner board', exact: true }).waitFor();
        await page.getByRole('link', { name: 'Synthetic reader board', exact: true }).waitFor();
        assert.equal(await page.getByRole('link', { name: 'Synthetic hidden board', exact: true }).count(), 0);
        await page.getByRole('link', { name: 'Synthetic owner board', exact: true }).click();
        await page.getByRole('button', { name: 'Projects', exact: true }).click();

        stage = 'real issue creation and persisted metadata';
        await page.getByRole('button', { name: '+ New issue' }).click();
        const picker = page.getByLabel('Assignee (optional)');
        await picker.getByRole('option', { name: 'You (owner)' }).waitFor({ state: 'attached' });
        await picker.selectOption(fixture.actor);
        await page.getByLabel('Title', { exact: true }).fill(title);
        await page.getByLabel('Description').fill('Synthetic acceptance evidence');
        await page.getByLabel('Priority').selectOption('high');
        await page.getByLabel('Due date (optional)').fill('2030-01-02');
        await page.getByLabel('Due timezone (IANA)').fill('Europe/Berlin');
        await page.getByRole('button', { name: 'Create issue', exact: true }).click();
        await page.getByRole('heading', { name: title + ' #1' }).waitFor();
        await page.getByRole('button', { name: 'Back to board' }).click();
        const created = await persisted(fixture.owner);
        assert.equal(created.length, 1);
        assert.equal(created[0].number, 1);
        assert.equal(created[0].state, 'todo');
        assert.equal(created[0].version, 1);
        assert.equal(created[0].assigneeId, fixture.actor);
        assert.equal(created[0].priority, 'high');
        assert.equal(created[0].dueDate, '2030-01-02');
        assert.equal(created[0].dueTimezone, 'Europe/Berlin');
        assert.equal(created[0].body, 'Synthetic acceptance evidence');

        stage = 'accessible move and native drag';
        const move = page.getByLabel('Move to · issue #1');
        await move.focus();
        await move.press('ArrowDown');
        await column('In progress').getByRole('button', { name: title }).waitFor();
        await page.waitForFunction(() => document.activeElement?.getAttribute('aria-label') === 'Move to · issue #1');
        const afterMove = (await persisted(fixture.owner))[0];
        assert.equal(afterMove.state, 'in_progress');
        assert.equal(afterMove.version, 2);
        await column('In progress').locator('.pf-drag-handle').dragTo(column('Done'));
        await column('Done').getByRole('button', { name: title }).waitFor();
        const afterDrag = (await persisted(fixture.owner))[0];
        assert.deepEqual(afterDrag, { ...created[0], state: 'done', version: 3 });

        stage = 'concurrent update and truthful conflict refresh';
        assert.equal(await patch(fixture.owner, created[0].id, { expectedVersion: 3, state: 'todo' }), 200);
        await page.getByLabel('Move to · issue #1').selectOption('in_progress');
        await page.getByRole('alert').filter({ hasText: 'conflicts' }).waitFor();
        await column('To do').getByRole('button', { name: title }).waitFor();
        const afterConflict = await persisted(fixture.owner);
        assert.deepEqual(afterConflict, [{ ...created[0], state: 'todo', version: 4 }]);
        assert.equal(await page.getByRole('button', { name: title, exact: true }).count(), 1);
        for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }, { width: 320, height: 568 }]) {
            await page.setViewportSize(viewport);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'board horizontal overflow');
        }

        stage = 'reload and list/board parity';
        await page.reload();
        await page.getByRole('button', { name: 'Issues', exact: true }).click();
        await page.getByRole('button', { name: title, exact: true }).waitFor();
        await page.getByRole('button', { name: 'Projects', exact: true }).click();
        await column('To do').getByRole('button', { name: title }).waitFor();

        stage = 'reader and cross-repository denial';
        assert.equal(await patch(fixture.owner, fixture.readerIssue, { expectedVersion: 1, state: 'done' }), 404);
        await page.goto(forge + '/workspace/repositories/' + fixture.reader);
        await page.getByRole('button', { name: 'Projects', exact: true }).click();
        await page.getByRole('button', { name: 'Synthetic read-only issue', exact: true }).waitFor();
        assert.equal(await page.getByRole('button', { name: '+ New issue' }).count(), 0);
        assert.equal(await page.getByLabel('Move to').count(), 0);
        assert.equal(await page.locator('.pf-drag-handle').count(), 0);
        assert.equal(await patch(fixture.reader, fixture.readerIssue, { expectedVersion: 1, state: 'done' }), 403);
        assert.equal((await persisted(fixture.reader))[0].state, 'todo');
        const hidden = await page.request.get(forge + '/workspace/repositories/' + fixture.hidden + '/issues', {
            headers: { Accept: 'application/json' },
        });
        assert.equal(hidden.status(), 404);
        assert.deepEqual(errors, []);
        await context.close();
        console.log('PASS: real Forge login, owner issue metadata, state-only movement, drag, conflict refresh, responsive board, persistence, reader and cross-repository denial');
    } finally {
        await browser.close();
    }
})().catch(error => {
    // Omit browser traces, cookies, request bodies and login input values.
    console.error('Live Forge issue acceptance failed:', stage, error.name);
    process.exitCode = 1;
});
