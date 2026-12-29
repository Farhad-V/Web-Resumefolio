const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const forgeRoot = path.resolve(__dirname, '../../ProjectForge');
const fixture = '/tests/browser/issue-workspace/';
const repo = '11111111-1111-4111-8111-111111111111';
const self = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const reader = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const writer = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
const issueId = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
(async () => {
    // Exercise the real React component with deterministic HTTP contracts.
    // The corresponding Laravel feature tests cover database and identity authority.
    const vitePath = require.resolve('vite', { paths: [forgeRoot] });
    const { createServer } = await import(pathToFileURL(vitePath).href);
    const server = await createServer({
        root: forgeRoot,
        configFile: path.join(forgeRoot, 'tests/browser/issue-workspace/vite.config.mjs'),
        server: { host: '127.0.0.1', port: 0 },
    });
    let browser;
    try {
        await server.listen();
        const base = 'http://127.0.0.1:' + server.httpServer.address().port;
        browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
        for (const viewport of [{width:1280,height:800},{width:390,height:844},{width:320,height:568}]) {
            const context = await browser.newContext({viewport});
            await context.addCookies([{name:'XSRF-TOKEN',value:'synthetic',url:base}]);
            const page = await context.newPage();
            const errors=[]; page.on('pageerror', e=>errors.push(e.message));
            let issue = null, memberRequests=0, mutableMembers = true, conflict=false;
            await page.route('**/workspace/repositories/**', async route => {
                const req=route.request(), url=new URL(req.url());
                const json=(data,status=200)=>route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
                if (url.pathname.endsWith('/issue-assignees')) {
                    memberRequests++;
                    if (url.searchParams.get('cursor')===reader) return json({data:[{id:writer,role:'writer',isSelf:false}],nextCursor:null});
                    return json({data:[{id:self,role:'owner',isSelf:true},...(mutableMembers?[{id:reader,role:'reader',isSelf:false}]:[])],nextCursor:mutableMembers?reader:null});
                }
                if (req.method()==='GET') return json({data:issue?[issue]:[],nextCursor:null});
                const body=req.postDataJSON();
                assert.ok(req.headers()['idempotency-key']);
                if(req.method()==='POST') {
                    assert.equal(body.assigneeId,writer);
                    assert.equal(body.dueDate,'2030-01-02');
                    issue={id:issueId,repositoryId:repo,number:1,version:1,state:'todo',...body};
                    return json({data:issue},201);
                }
                if(conflict) { conflict=false; return json({error:{code:'version_conflict'}},409); }
                assert.equal(body.expectedVersion,issue.version);
                const {expectedVersion,...changes}=body;
                if ('assigneeId' in changes && changes.assigneeId===reader && !mutableMembers) return json({},422);
                issue={...issue,...changes,version:issue.version+1};
                return json({data:issue});
            });
            await page.goto(base+fixture);
            await page.getByRole('button',{name:'+ New issue'}).click();
            const picker=page.getByLabel('Assignee (optional)');
            await picker.getByRole('option',{name:'You (owner)'}).waitFor({state:'attached'});
            assert.equal(await picker.locator('option').count(),3);
            await page.getByRole('button',{name:'Load more members'}).click();
            await picker.getByRole('option',{name:'writer · '+writer}).waitFor({state:'attached'});
            assert.equal(await picker.locator('option').count(),4);
            await picker.selectOption(writer);
            await page.getByLabel('Title',{exact:true}).fill('Portfolio QA');
            await page.getByLabel('Priority').selectOption('high');
            await page.getByLabel('Due date (optional)').fill('2030-01-02');
            await page.getByLabel('Due timezone (IANA)').fill('Europe/Berlin');
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1),'form horizontal overflow');
            await page.getByRole('button',{name:'Create issue',exact:true}).click();
            await page.getByRole('heading',{name:'Portfolio QA #1'}).waitFor();
            await page.getByRole('button',{name:'Back to board'}).click();
            await page.getByLabel('Move to · issue #1').focus();
            await page.getByLabel('Move to · issue #1').selectOption('in_progress');
            await page.getByText('Issue #1 saved.').waitFor();
            await page.locator('.pf-kanban-column').filter({has:page.getByRole('heading',{name:/In progress/})}).getByRole('button',{name:'Portfolio QA'}).waitFor();
            await page.waitForFunction(() => document.activeElement?.getAttribute('aria-label') === 'Move to · issue #1');
            assert.equal(issue.assigneeId,writer); assert.equal(issue.priority,'high'); assert.equal(issue.dueDate,'2030-01-02');
            assert.equal(await page.getByRole('heading',{name:'Portfolio QA #1'}).count(),0);
            conflict=true;
            await page.getByLabel('Move to').selectOption('done');
            await page.getByRole('alert').filter({hasText:'conflicts'}).waitFor();
            assert.equal(issue.state,'in_progress');
            await page.getByRole('button',{name:'Portfolio QA'}).click();
            await page.getByRole('button',{name:'Edit issue'}).click();
            await picker.getByRole('option',{name:'reader · '+reader}).waitFor({state:'attached'});
            await picker.selectOption(reader);
            mutableMembers=false;
            await page.getByRole('button',{name:'Save changes'}).click();
            await page.getByRole('alert').filter({hasText:'current assignee eligibility'}).waitFor();
            await picker.getByRole('option',{name:/Current assignee/}).waitFor({state:'attached'});
            await picker.selectOption('');
            await page.getByRole('button',{name:'Save changes'}).click();
            await page.getByRole('heading',{name:'Portfolio QA #1'}).waitFor();
            assert.equal(issue.assigneeId,null);
            assert.ok(memberRequests>=4);
            await page.goto(base+fixture+'?reader=1');
            await page.getByRole('button',{name:'Portfolio QA'}).waitFor();
            assert.equal(await page.getByRole('button',{name:'+ New issue'}).count(),0);
            assert.equal(await page.getByLabel('Move to').count(),0);
            assert.deepEqual(errors,[]);
            console.log('PASS',viewport.width+'x'+viewport.height,'member paging, assignment, metadata-preserving move, stay on board, stale conflict, revoked selection recovery, reader controls, no errors');
            await context.close();
        }
    } finally {
        if (browser) await browser.close();
        await server.close();
    }
})().catch(err=>{console.error(err);process.exitCode=1;});
