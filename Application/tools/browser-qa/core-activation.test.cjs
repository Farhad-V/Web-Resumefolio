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
                const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
                const token='c40e'.repeat(16),open=async(hash=token)=>{await page.goto(base+fixture+'?auth=activate'+(hash?'#'+hash:''));await page.waitForLoadState('networkidle');};
                const reply=errors=>({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ActivateAccount',props:{errors,workspace:null},url:'/activate',version:null})});
                await open();await page.getByLabel('Password',{exact:true}).waitFor();
                assert.equal(new URL(page.url()).hash,'','A delayed initial resolve must not restore invitation fragments');
                assert.ok(!await page.evaluate(token=>JSON.stringify([history.state,localStorage,sessionStorage]).includes(token),token));
                let writes=0,release,received;const pending=new Promise(resolve=>{release=resolve;}),reached=new Promise(resolve=>{received=resolve;});
                await page.route('**/activate',async route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{token,password:'A synthetic invitation password!',password_confirmation:'A synthetic invitation password!'});received();await pending;await route.fulfill(reply({password_confirmation:'The confirmation needs review.'}));});
                await page.getByLabel('Password',{exact:true}).fill('A synthetic invitation password!');await page.getByLabel('Confirm password',{exact:true}).fill('A synthetic invitation password!');await page.getByRole('button',{name:'Activate account',exact:true}).click();await reached;
                assert.ok(await page.getByLabel('Password',{exact:true}).isDisabled());await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);release();
                await page.getByText('The confirmation needs review.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');
                assert.equal(await page.getByLabel('Confirm password',{exact:true}).getAttribute('aria-invalid'),'true');assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');assert.equal(await page.getByLabel('Confirm password',{exact:true}).inputValue(),'');
                const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                if(process.env.RF_SECURITY_SHOTS){fs.mkdirSync(process.env.RF_SECURITY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_SECURITY_SHOTS,`activation-${engine}-${width}-${theme}.png`),fullPage:true});}
                await page.unroute('**/activate');await page.route('**/activate',route=>route.fulfill(reply({token:'This invitation is unavailable. Ask your administrator for help.'})));
                await page.getByLabel('Password',{exact:true}).fill('A synthetic invitation password!');await page.getByLabel('Confirm password',{exact:true}).fill('A synthetic invitation password!');await page.getByRole('button',{name:'Activate account',exact:true}).click();await page.getByText('This invitation is unavailable. Ask your administrator for help.',{exact:true}).waitFor();
                await page.unroute('**/activate');await open('');await page.getByRole('alert').waitFor();assert.equal(await page.locator('form').count(),0);
                await open();await page.route('**/activate',route=>route.abort('failed'));await page.getByLabel('Password',{exact:true}).fill('A synthetic invitation password!');await page.getByLabel('Confirm password',{exact:true}).fill('A synthetic invitation password!');await page.getByRole('button',{name:'Activate account',exact:true}).click();
                await page.getByText('Could not confirm the response. Start again before submitting another request.',{exact:true}).waitFor();assert.ok(await page.getByRole('button',{name:'Activate account',exact:true}).isDisabled());assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');assert.equal(await page.getByRole('link',{name:'Go to sign in',exact:true}).getAttribute('href'),'/login');assert.deepEqual(errors,[]);
                console.log(`PASS activation ${engine} ${width}px ${theme}: delayed fragment/history, exact payload, field error/focus, duplicate lock, missing/unavailable link and unknown outcome`);
            }finally{await context.close();}
        }
    }finally{if(browser)await browser.close();await server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
