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
                const reply=(enabled,secret=null,errors={})=>({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'TwoFactorSetup',props:{enabled,mandatory:false,secret,qr:null,errors,workspace:{accountLabel:'Morgan Taylor',canAdmin:false,forge:{state:'not_entitled',url:null}}},url:'/security/two-factor',version:null})});
                for(const operation of ['prepare','disable'])for(const failure of ['network','http']){
                    await open(operation==='prepare'?'off':'enabled');await page.route('**/user/two-factor-authentication',route=>{writes++;assert.equal(route.request().method(),operation==='prepare'?'POST':'DELETE');assert.deepEqual(route.request().postDataJSON(),{});return failure==='network'?route.abort('failed'):route.fulfill({status:503,body:'Unavailable'});});
                    if(operation==='prepare')await page.getByRole('button',{name:'Set up authenticator',exact:true}).click();
                    else {await page.getByRole('button',{name:'Disable two-factor authentication',exact:true}).click();await page.getByRole('checkbox',{name:'I understand the effect of this security change.',exact:true}).check();await page.getByRole('button',{name:'Confirm disabling authenticator',exact:true}).click();}
                    await page.getByText('Could not confirm the response',{exact:true}).waitFor();
                    assert.ok(await page.getByRole('button',{name:operation==='prepare'?'Set up authenticator':'Confirm disabling authenticator',exact:true}).isDisabled(),'An uncertain authenticator mutation must not unlock another write');
                    await page.getByText('Could not confirm whether your authenticator changed.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='security-errors');
                    assert.equal(await page.getByRole('link',{name:'Check authenticator status',exact:true}).getAttribute('href'),'/security/two-factor');
                    if(operation==='disable'&&failure==='network'){
                        const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        if(process.env.RF_SECURITY_SHOTS){fs.mkdirSync(process.env.RF_SECURITY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_SECURITY_SHOTS,`factor-mutations-${engine}-${width}-${theme}.png`),fullPage:true});}
                    }
                    await page.unroute('**/user/two-factor-authentication');
                }
                assert.equal(writes,4);await open('off');let release,received;const pending=new Promise(resolve=>{release=resolve;}),reached=new Promise(resolve=>{received=resolve;});
                await page.route('**/user/two-factor-authentication',async route=>{writes++;received();await pending;await route.fulfill(reply(false,'SYNTHETICSETUPKEY'));});
                await page.getByRole('button',{name:'Set up authenticator',exact:true}).click();await reached;assert.ok(await page.getByRole('button',{name:'Preparing…',exact:true}).isDisabled());release();await page.getByLabel('Authenticator code',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.textContent==='Two-factor authentication');assert.equal(writes,5);
                await page.unroute('**/user/two-factor-authentication');await open('enabled');await page.route('**/user/two-factor-authentication',route=>{writes++;return route.fulfill(reply(false));});
                await page.getByRole('button',{name:'Disable two-factor authentication',exact:true}).click();await page.getByRole('checkbox',{name:'I understand the effect of this security change.',exact:true}).check();await page.getByRole('button',{name:'Confirm disabling authenticator',exact:true}).click();await page.getByRole('button',{name:'Set up authenticator',exact:true}).waitFor();assert.equal(await page.locator('.security-confirmation').count(),0);assert.equal(writes,6);assert.deepEqual(errors,[]);
                console.log(`PASS factor mutations ${engine} ${width}px ${theme}: exact methods/payloads, network/HTTP uncertainty lock, focus/receiving link, pending preparation and explicit successful prepare/disable`);
            }finally{await context.close();}
        }
    }finally{if(browser)await browser.close();await server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
