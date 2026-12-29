const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const forgeRoot = path.resolve(__dirname, '../../ProjectForge');
const fixture = '/tests/browser/membership/';
const repo = '11111111-1111-4111-8111-111111111111';
const self = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const member = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const inactive = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

(async () => {
    const { createServer } = await import(pathToFileURL(require.resolve('vite', { paths: [forgeRoot] })).href);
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
            const errors=[]; page.on('pageerror', e => errors.push(e.message));
            let version=1, grants=new Map([[self,'owner'],[inactive,'reader']]), conflict=false, denied=false, writes=0, pages=0;
            await page.route('**/workspace/repositories/**', async route => {
                const req=route.request(), url=new URL(req.url());
                const json=(data,status=200)=>route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
                if (denied) return json({},403);
                if (req.method()==='GET') {
                    const cursor=url.searchParams.get('cursor');
                    if (cursor) {
                        pages++;
                        assert.equal(url.searchParams.get('version'),String(version));
                    }
                    const all=[...grants].sort().map(([id,role])=>({id,role,isSelf:id===self,active:id!==inactive}));
                    // Short deterministic pages exercise the same cursor contract.
                    const remaining=all.filter(m=>!cursor||m.id>cursor);
                    return json({repositoryId:repo,version,data:remaining.slice(0,2),nextCursor:remaining.length>2?remaining[1].id:null});
                }
                writes++;
                assert.equal(req.method(),'PATCH');
                assert.equal(req.headers()['x-xsrf-token'],'synthetic');
                const id=url.pathname.split('/').pop(), body=req.postDataJSON();
                assert.notEqual(id,self);
                assert.equal(body.expectedVersion,version);
                if (conflict) { conflict=false;version++;return json({error:{code:'version_conflict'}},409); }
                if (body.role===null) grants.delete(id); else grants.set(id,body.role);
                version++;
                return json({data:{repositoryId:repo,memberId:id,role:body.role,version}});
            });
            await page.goto(base+fixture);
            await page.getByText(self,{exact:true}).waitFor();
            assert.equal(await page.getByRole('button',{name:'Edit access for '+self}).count(),0);
            await page.getByLabel('ProjectForge actor ID').fill(member);
            await page.getByLabel('Access role').selectOption('reader');
            await page.getByRole('button',{name:'Save access'}).click();
            await page.getByText('Access saved.').waitFor();
            await page.getByText(member,{exact:true}).waitFor();
            assert.equal(grants.get(member),'reader');
            await page.getByRole('button',{name:'Next page'}).click();
            await page.getByText(inactive,{exact:true}).waitFor();
            await page.getByRole('button',{name:'Edit access for '+inactive}).click();
            assert.equal(await page.getByLabel('Access role').inputValue(),'remove');
            assert.ok(await page.getByRole('button',{name:'Remove access'}).isDisabled());
            await page.getByLabel('Confirm removal of this repository grant').check();
            await page.getByRole('button',{name:'Remove access'}).click();
            await page.getByText('Access removed.').waitFor();
            await page.getByText(member,{exact:true}).waitFor();
            assert.equal(grants.has(inactive),false);
            await page.getByRole('button',{name:'Edit access for '+member}).click();
            await page.getByLabel('Access role').selectOption('writer');
            conflict=true;
            await page.getByRole('button',{name:'Save access'}).click();
            await page.getByRole('alert').filter({hasText:'changed elsewhere'}).waitFor();
            await page.getByRole('button',{name:'Edit access for '+member}).click();
            assert.equal(grants.get(member),'reader');
            await page.getByLabel('Access role').selectOption('writer');
            await page.getByRole('button',{name:'Save access'}).click();
            await page.getByText('Access saved.').waitFor();
            await page.getByText(member,{exact:true}).waitFor();
            assert.equal(grants.get(member),'writer');
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1),'membership horizontal overflow');
            denied=true;
            await page.getByRole('button',{name:'Reload members'}).click();
            await page.getByRole('alert').filter({hasText:'no longer available'}).waitFor();
            assert.equal(await page.getByText(member,{exact:true}).count(),0);
            assert.equal(await page.getByLabel('Access role').count(),0);
            assert.equal(writes,4);
            assert.equal(pages,1);
            assert.deepEqual(errors,[]);
            console.log('PASS',viewport.width+'x'+viewport.height,'grant, paging, inactive revoke confirmation, conflict recovery, role change, denied cleanup, no overflow/errors');
            await context.close();
        }
    } finally {
        if (browser) await browser.close();
        await server.close();
    }
})().catch(err=>{console.error(err);process.exitCode=1;});
