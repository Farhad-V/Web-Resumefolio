const {chromium,firefox,webkit}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs');
const {pathToFileURL}=require('node:url');
const root=path.resolve(__dirname,'../../Core'),fixture='/tests/browser/account-security/';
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
                const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));let writes=0;
                const open=async mode=>{await page.goto(base+fixture+'?factor='+mode);await page.getByRole('heading',{name:'Two-factor authentication',exact:true}).waitFor();};
                async function review(){await page.getByRole('button',{name:'Generate new recovery codes',exact:true}).click();await page.getByRole('checkbox',{name:'I understand the effect of this security change.',exact:true}).check();}
                for(const failure of ['network','http','malformed']){
                    await open('enabled');await page.route('**/user/two-factor-recovery-codes',route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{code:''});return failure==='network'?route.abort('failed'):failure==='http'?route.fulfill({status:500,body:'Unavailable'}):route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({recovery_codes:[]})});});
                    await review();await page.getByRole('button',{name:'Confirm new recovery codes',exact:true}).click();await page.locator('#security-errors').waitFor();
                    assert.ok(await page.getByRole('button',{name:'Confirm new recovery codes',exact:true}).isDisabled(),'An uncertain recovery-code response must lock another rotation');
                    await page.waitForFunction(()=>document.activeElement?.id==='security-errors');await page.getByText('Could not confirm whether your recovery codes changed.',{exact:true}).waitFor();
                    assert.equal(await page.getByRole('link',{name:'Check authenticator status',exact:true}).getAttribute('href'),'/security/two-factor');
                    assert.ok(await page.getByRole('button',{name:'Disable two-factor authentication',exact:true}).isDisabled());assert.equal(await page.getByRole('list',{name:'One-use recovery codes'}).count(),0);
                    if(failure==='network'){
                        const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        if(process.env.RF_SECURITY_SHOTS){fs.mkdirSync(process.env.RF_SECURITY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_SECURITY_SHOTS,`factor-response-${engine}-${width}-${theme}.png`),fullPage:true});}
                    }
                    await page.unroute('**/user/two-factor-recovery-codes');
                }
                assert.equal(writes,3);await open('pending');let release,received;const pending=new Promise(resolve=>{release=resolve;}),reached=new Promise(resolve=>{received=resolve;});
                await page.route('**/user/confirmed-two-factor-authentication',async route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{code:'123456'});received();await pending;await route.fulfill({status:422,contentType:'application/json',body:'{}'});});
                const code=page.getByLabel('Authenticator code',{exact:true});await code.fill('123456');await page.getByRole('button',{name:'Verify and show recovery codes',exact:true}).click();await reached;assert.ok(await code.isDisabled());
                await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,4);release();await page.waitForFunction(()=>document.activeElement?.id==='security-errors');assert.equal(await code.inputValue(),'');assert.ok(await code.isEnabled());assert.equal(await code.getAttribute('aria-invalid'),'true');
                await page.unroute('**/user/confirmed-two-factor-authentication');await page.route('**/user/confirmed-two-factor-authentication',route=>{writes++;return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({recovery_codes:['synthetic-response-only-one','synthetic-response-only-two']})});});
                await code.fill('123456');await page.getByRole('button',{name:'Verify and show recovery codes',exact:true}).click();await page.getByRole('heading',{name:'Save your recovery codes',exact:true}).waitFor();assert.equal(await page.getByRole('list',{name:'One-use recovery codes'}).locator('li').count(),2);assert.ok(!await page.evaluate(()=>JSON.stringify([history.state,localStorage,sessionStorage]).includes('synthetic-response-only')));assert.deepEqual(errors,[]);
                console.log(`PASS factor response ${engine} ${width}px ${theme}: network/HTTP/malformed uncertainty locked, focused feedback, receiving link, validation retry, pending duplicate lock and memory-only codes`);
            }finally{await context.close();}
        }
    }finally{if(browser)await browser.close();await server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
