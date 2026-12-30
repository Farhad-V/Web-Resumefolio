const {chromium}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {qualityState,Client}=require('./quality-http.cjs');
let stage='initialize';
(async()=>{
    const {state,root,fixture}=qualityState(process.argv[2]);assert.equal(fixture.purpose,'live-administration');
    const admin=fixture.users.find(user=>user.role==='admin');assert.ok(admin);
    const browser=await chromium.launch({executablePath:process.env.RF_CHROMIUM||undefined});
    try{
        const context=await browser.newContext({viewport:{width:1280,height:900},reducedMotion:'reduce'}),page=await context.newPage(),errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        async function password(page,value){await page.getByLabel('Password',{exact:true}).fill(value);await page.getByRole('button',{name:'Sign in',exact:true}).click();}
        async function refused(page,field){await page.getByRole('alert').waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');await page.getByRole('button',{name:'Please wait…',exact:true}).waitFor({state:'hidden'});await field.waitFor({state:'attached'});assert.equal(await field.getAttribute('aria-invalid'),'true');assert.equal(await field.inputValue(),'');}
        stage='real invalid password';await page.goto(state.urls.core+'/login');await page.getByLabel('Email address',{exact:true}).fill(admin.email);await password(page,'Incorrect synthetic password.');
        await page.getByRole('alert').waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');
        await page.getByRole('button',{name:'Please wait…',exact:true}).waitFor({state:'hidden'});
        assert.equal(await page.getByLabel('Email address',{exact:true}).getAttribute('aria-invalid'),'true');assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');
        stage='real password and invalid recovery code';await password(page,admin.password);await page.waitForURL('**/two-factor-challenge');
        await page.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();await page.waitForFunction(()=>document.activeElement?.id==='code');
        await page.getByLabel('Recovery code',{exact:true}).fill('invalid-synthetic-not-a-real-code');await page.getByRole('button',{name:'Verify sign-in',exact:true}).click();await refused(page,page.getByLabel('Recovery code',{exact:true}));
        stage='switch with cleared errors and codes';await page.getByRole('button',{name:'Use an authenticator code',exact:true}).click();await page.waitForFunction(()=>document.activeElement?.id==='code');
        assert.equal(await page.getByRole('alert').count(),0);assert.equal(await page.getByLabel('Authenticator code',{exact:true}).inputValue(),'');assert.equal(await page.getByLabel('Authenticator code',{exact:true}).getAttribute('inputmode'),'numeric');
        await page.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();
        stage='real successful second factor';await page.getByLabel('Recovery code',{exact:true}).fill(admin.recoveryCode);await page.getByRole('button',{name:'Verify sign-in',exact:true}).click();await page.waitForURL('**/workspace');
        assert.ok(!await page.evaluate(secret=>JSON.stringify([localStorage,sessionStorage]).includes(secret),admin.recoveryCode));
        const actor=new Client(state.urls.core);for(const cookie of await context.cookies())actor.cookies.set(cookie.name,cookie.value);
        assert.equal((await actor.request('/admin/accounts')).status,200);
        stage='real password confirmation refusal';await page.goto(state.urls.core+'/user/confirm-password');await page.getByLabel('Password',{exact:true}).fill('Incorrect synthetic password.');await page.getByRole('button',{name:'Confirm password',exact:true}).click();await refused(page,page.getByLabel('Password',{exact:true}));
        const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);
        stage='real successful password confirmation';await page.getByLabel('Password',{exact:true}).fill(admin.password);await page.getByRole('button',{name:'Confirm password',exact:true}).click();await page.waitForURL('**/security/two-factor');
        stage='reviewed real recovery-code rotation';await page.getByRole('button',{name:'Generate new recovery codes',exact:true}).click();await page.getByRole('checkbox',{name:'I understand the effect of this security change.',exact:true}).check();await page.getByRole('button',{name:'Confirm new recovery codes',exact:true}).click();
        await page.getByRole('heading',{name:'Save your recovery codes',exact:true}).waitFor();const newCodes=await page.getByRole('list',{name:'One-use recovery codes'}).locator('li').allTextContents();assert.ok(newCodes.length>0&&newCodes.length<=32);
        await page.waitForFunction(()=>document.activeElement?.textContent==='Save your recovery codes');assert.ok(!await page.evaluate(code=>JSON.stringify([history.state,localStorage,sessionStorage]).includes(code),newCodes[0]));
        stage='newly displayed recovery code admits a fresh sign-in';const newContext=await browser.newContext(),newPage=await newContext.newPage();
        await newPage.goto(state.urls.core+'/login');await newPage.getByLabel('Email address',{exact:true}).fill(admin.email);await password(newPage,admin.password);await newPage.waitForURL('**/two-factor-challenge');await newPage.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();await newPage.getByLabel('Recovery code',{exact:true}).fill(newCodes[0]);await newPage.getByRole('button',{name:'Verify sign-in',exact:true}).click();await newPage.waitForURL('**/workspace');
        stage='consumed recovery code remains refused';const replayContext=await browser.newContext(),replay=await replayContext.newPage();replay.on('pageerror',error=>errors.push(error.message));
        await replay.goto(state.urls.core+'/login');await replay.getByLabel('Email address',{exact:true}).fill(admin.email);await password(replay,admin.password);await replay.waitForURL('**/two-factor-challenge');
        await replay.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();await replay.getByLabel('Recovery code',{exact:true}).fill(admin.recoveryCode);await replay.getByRole('button',{name:'Verify sign-in',exact:true}).click();await refused(replay,replay.getByLabel('Recovery code',{exact:true}));
        stage='newly consumed recovery code is also refused';await replay.getByLabel('Recovery code',{exact:true}).fill(newCodes[0]);await replay.getByRole('button',{name:'Verify sign-in',exact:true}).click();await refused(replay,replay.getByLabel('Recovery code',{exact:true}));
        assert.equal(new URL(replay.url()).pathname,'/two-factor-challenge');assert.equal((await actor.request('/admin/accounts')).status,200);assert.deepEqual(errors,[]);
        const result={run:state.run,revision:state.activeRevision||state.revision,images:state.images,mockedRequests:false,realBrowserAndLaravelMySql:true,
            checks:['invalid password and focused field-linked error','sensitive field clearing','real password sign-in','invalid recovery-code refusal','method switch clears codes/errors and focuses selected field','valid one-use recovery code accepted by ordinary handler','actual administrative receiving access after factor','invalid and valid password confirmation','reviewed real recovery-code rotation and focused one-time display','newly displayed recovery code admits a fresh sign-in','consumed original and newly displayed recovery codes refused in a new pending sign-in','existing verified session remains admitted','new codes absent from history and local/session storage'],
            automatedAccessibilityViolations:analysis.violations.length,incompleteAccessibilityRules:analysis.incomplete.map(item=>item.id),passed:true};
        fs.writeFileSync(path.join(root,'live-authentication-result.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result,null,2));
    }finally{await browser.close();}
})().catch(error=>{console.error(`Live authentication failed at ${stage}: ${error.name}`);process.exitCode=1;});
