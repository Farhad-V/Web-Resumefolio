const {chromium,firefox,webkit}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs');
const {pathToFileURL}=require('node:url');
const root=path.resolve(__dirname,'../../Core'),fixture='/tests/browser/account-security/';
const workspace={accountLabel:'Morgan Taylor',canAdmin:true,forge:{state:'not_entitled',url:null}};
(async()=>{
    const {createServer}=await import(pathToFileURL(require.resolve('vite',{paths:[root]})).href);
    const server=await createServer({root,configFile:path.join(root,fixture,'vite.config.mjs'),server:{host:'127.0.0.1',port:0}});let browser;
    try{
        await server.listen();const base='http://127.0.0.1:'+server.httpServer.address().port;
        const engine=process.env.RF_SECURITY_ENGINE||'chromium';browser=await({chromium,firefox,webkit}[engine]).launch(engine==='chromium'?{executablePath:process.env.RF_CHROMIUM||undefined}:{});
        for(const width of [1280,390,320])for(const theme of ['light','dark']){
            const context=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce'});
            try{
                await context.addInitScript(theme=>{const apply=()=>{if(document.documentElement)document.documentElement.dataset.theme=theme;};apply();document.addEventListener('DOMContentLoaded',apply,{once:true});},theme);
                const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
                const open=async()=>{await page.goto(base+fixture+'?invite=1');await page.getByRole('heading',{name:'Invite an account',exact:true}).waitFor();};
                const reply=(errors={},status)=>({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'InviteAccount',props:{errors,status,workspace},url:'/admin/invitations',version:null})});
                await open();const email=page.getByLabel('Email address',{exact:true}),button=page.getByRole('button',{name:'Send invitation',exact:true});
                let writes=0,release,received;const pending=new Promise(resolve=>{release=resolve;}),reached=new Promise(resolve=>{received=resolve;});
                await page.route('**/admin/invitations',async route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{email:'recipient@example.test'});received();await pending;await route.fulfill(reply({email:'An account already exists for this email.'}));});
                await email.fill('recipient@example.test');await button.focus();await page.keyboard.press('Enter');await reached;
                assert.ok(await email.isDisabled(),'Invitation recipient must be locked while its request is pending');await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);release();
                await page.getByText('An account already exists for this email.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='invitation-errors');assert.equal(await email.getAttribute('aria-invalid'),'true');assert.equal(await email.getAttribute('aria-describedby'),'email-error');assert.equal(await email.inputValue(),'recipient@example.test');assert.ok(await email.isEnabled());
                const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                if(process.env.RF_SECURITY_SHOTS){fs.mkdirSync(process.env.RF_SECURITY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_SECURITY_SHOTS,`invitation-request-${engine}-${width}-${theme}.png`),fullPage:true});}
                await page.unroute('**/admin/invitations');await page.route('**/admin/invitations',route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{email:'another@example.test'});return route.fulfill(reply({},'Invitation queued. Delivery has not yet been confirmed.'));});
                await email.fill('another@example.test');await button.click();await page.waitForFunction(()=>document.activeElement?.id==='invitation-status');assert.equal(await email.inputValue(),'');assert.equal(await page.locator('#invitation-errors').count(),0);assert.equal(writes,2);
                await page.unroute('**/admin/invitations');await open();await page.route('**/admin/invitations',route=>{writes++;return route.abort('failed');});await email.fill('uncertain@example.test');await button.click();
                await page.getByText('Could not confirm whether the invitation was queued.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='invitation-errors');assert.ok(await email.isDisabled());assert.ok(await button.isDisabled());
                await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,3);assert.equal(await page.getByRole('link',{name:'Check saved accounts',exact:true}).getAttribute('href'),'/admin/accounts');assert.deepEqual(errors,[]);
                await page.unroute('**/admin/invitations');await open();await page.route('**/admin/invitations',route=>{writes++;return route.fulfill({status:500,contentType:'text/html',body:'Synthetic unavailable response'});});
                await email.fill('uncertain-http@example.test');await button.click();await page.getByText('Could not confirm whether the invitation was queued.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='invitation-errors');assert.ok(await email.isDisabled());assert.ok(await button.isDisabled());
                await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,4);assert.deepEqual(errors,[]);
                console.log(`PASS invitation request ${engine} ${width}px ${theme}: exact payload, keyboard, pending duplicate lock, validation retry, queued focus/reset, network/HTTP unknown outcome lock and saved-account receiving link`);
            }finally{await context.close();}
        }
    }finally{if(browser)await browser.close();await server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
