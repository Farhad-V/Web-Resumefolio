const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { pathToFileURL } = require('node:url');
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
                await context.addCookies([{name:'XSRF-TOKEN',value:'synthetic',url:base}]);
                const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
                const reply=(mode,url,errors)=>({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'AuthForm',props:{mode,errors,workspace:null},url,version:null})});
                const open=mode=>page.goto(base+fixture+'?auth='+mode+(mode==='reset'?'#token=synthetic-reset-only&email=person%40example.test':''));
                let attempts=0;
                await page.route('**/two-factor-challenge',async route=>{attempts++;assert.deepEqual(route.request().postDataJSON(),{recovery_code:'invalid-synthetic-recovery-code'});await route.fulfill(reply('challenge','/two-factor-challenge',{code:'The code or sign-in context is invalid.'}));});
                await open('challenge');await page.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();
                await page.getByLabel('Recovery code',{exact:true}).fill('invalid-synthetic-recovery-code');await page.getByRole('button',{name:'Verify sign-in',exact:true}).click();
                await page.getByRole('alert').waitFor();
                assert.equal(await page.getByLabel('Recovery code',{exact:true}).getAttribute('aria-invalid'),'true','Recovery-code refusal must identify the invalid field');
                await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');
                assert.equal(await page.getByLabel('Recovery code',{exact:true}).inputValue(),'');assert.equal(attempts,1);
                const challengeAnalysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(challengeAnalysis.violations.map(item=>item.id),[]);
                await page.getByRole('button',{name:'Use an authenticator code',exact:true}).click();
                await page.waitForFunction(()=>document.activeElement?.id==='code');assert.equal(await page.getByRole('alert').count(),0);assert.equal(attempts,1);
                await page.unroute('**/two-factor-challenge');
                for(const [mode,action,field,message] of [['login','/login','email','Sign-in details could not be verified.'],['forgot','/forgot-password','email','Check the email address.'],['confirm','/user/confirm-password','password','The password is incorrect.'],['reset','/reset-password','password_confirmation','The confirmation does not match.']]){
                    let writes=0,release,received;const pending=new Promise(resolve=>{release=resolve;}),reached=new Promise(resolve=>{received=resolve;});
                    await page.route('**'+action,async route=>{writes++;const data=route.request().postDataJSON();assert.deepEqual(data,mode==='forgot'?{email:'person@example.test'}:mode==='confirm'?{password:'Synthetic long passphrase!'}:mode==='login'?{email:'person@example.test',password:'Synthetic long passphrase!'}:{email:'person@example.test',token:'synthetic-reset-only',password:'Synthetic long passphrase!',password_confirmation:'Synthetic long passphrase!'});received();await pending;await route.fulfill(reply(mode,action,{[field]:message}));});
                    await open(mode);
                    await page.waitForLoadState('networkidle');
                    if(['login','forgot','reset'].includes(mode))await page.getByLabel('Email address',{exact:true}).fill('person@example.test');
                    if(mode!=='forgot')await page.getByLabel(mode==='reset'?'New password':'Password',{exact:true}).fill('Synthetic long passphrase!');
                    if(mode==='reset'){
                        await page.getByLabel('Confirm new password',{exact:true}).fill('Synthetic long passphrase!');
                        assert.equal(new URL(page.url()).hash,'');assert.equal(new URL(page.url()).search,'');
                        assert.ok(!await page.evaluate(()=>JSON.stringify(history.state).includes('synthetic-reset-only')));
                        assert.ok(!await page.locator('body').innerText().then(text=>text.includes('synthetic-reset-only')));
                    }
                    await page.locator('button[type=submit]').click();await page.getByRole('button',{name:'Please wait…',exact:true}).waitFor();
                    await reached;
                    assert.ok(await page.locator('input').evaluateAll(nodes=>nodes.length>0&&nodes.every(node=>node.disabled||node.closest('fieldset[disabled]'))));
                    await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);
                    release();await page.getByText(message,{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');
                    const input=page.locator(field==='password_confirmation'?'#confirmation':'#'+field);
                    assert.equal(await input.getAttribute('aria-invalid'),'true');assert.equal(await input.getAttribute('aria-describedby'),'auth-error-'+field);
                    const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    if(process.env.RF_SECURITY_SHOTS&&mode==='reset'){fs.mkdirSync(process.env.RF_SECURITY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_SECURITY_SHOTS,`auth-${engine}-${width}-${theme}.png`),fullPage:true});}
                    await page.unroute('**'+action);
                }
                await page.route('**/reset-password',route=>route.fulfill(reply('reset','/reset-password',{token:'This recovery link is unavailable. Request a new link.'})));
                await open('reset');await page.getByLabel('New password',{exact:true}).fill('Synthetic long passphrase!');await page.getByLabel('Confirm new password',{exact:true}).fill('Synthetic long passphrase!');await page.getByRole('button',{name:'Reset password',exact:true}).click();
                await page.getByText('This recovery link is unavailable. Request a new link.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');
                assert.equal(await page.getByRole('link',{name:'Request a new recovery link',exact:true}).getAttribute('href'),'/forgot-password');
                await page.unroute('**/reset-password');await page.goto(base+fixture+'?auth=reset');await page.getByRole('alert').waitFor();assert.equal(await page.locator('form').count(),0);
                await page.route('**/login',route=>route.abort('failed'));await open('login');await page.getByLabel('Email address',{exact:true}).fill('person@example.test');await page.getByLabel('Password',{exact:true}).fill('Synthetic long passphrase!');await page.getByRole('button',{name:'Sign in',exact:true}).click();
                await page.getByText('Could not confirm the response. Start again before submitting another request.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');
                assert.ok(await page.getByRole('button',{name:'Sign in',exact:true}).isDisabled());assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');
                await page.unroute('**/login');
                await page.route('**/login',route=>{assert.equal(route.request().method(),'GET');return route.fulfill(reply('login','/login',{}));});
                await page.getByRole('link',{name:'Start sign-in again',exact:true}).click();await page.getByRole('alert').waitFor({state:'hidden'});
                assert.ok(await page.getByLabel('Password',{exact:true}).isEnabled());assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');
                await page.unroute('**/login');await open('reset');assert.deepEqual(errors,[]);
                console.log(`PASS auth forms ${engine} ${width}px ${theme}: five modes, field errors/focus, factor switch, pending duplicate lock, fragment privacy and unknown outcome`);
            }finally{await context.close();}
        }
    }finally{if(browser)await browser.close();await server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
