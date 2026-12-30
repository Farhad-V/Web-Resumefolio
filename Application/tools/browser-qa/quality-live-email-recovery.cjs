const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFile}=require('node:child_process');
const {promisify}=require('node:util');
const {randomUUID}=require('node:crypto');
const {qualityState,Client,pageProps}=require('./quality-http.cjs');
let stage='initialize';
const diagnostic=[];
(async()=>{
    const {state,root,fixture}=qualityState(process.argv[2]);assert.equal(state.mailCapture,true);assert.equal(fixture.purpose,'live-administration');
    assert.ok(!state.project.endsWith('-restore'));
    const definition=JSON.parse(fs.readFileSync(path.join(root,'compose.json'),'utf8').replace(/^\uFEFF/,''));
    assert.deepEqual(definition.services['core-mail'].ports||[],[]);assert.deepEqual(definition.services['core-mail'].networks,['quality']);assert.equal(definition.networks.quality.internal,true);
    assert.equal(definition.services['core-mail'].image,state.mailImage);assert.equal(definition.services['core-mail'].environment.MP_SMTP_RELAY_ALL,'false');
    assert.equal(definition.services.core.environment.APP_URL,state.urls.core);assert.equal(definition.services.forge.environment.MAIL_MAILER,'array');
    const ordinary=fixture.users.find(user=>user.role==='ordinary'),admin=fixture.users.find(user=>user.role==='admin');assert.ok(ordinary&&admin);
    const captured=[];
    async function mail(recipient){
        const {stdout}=await promisify(execFile)('docker',['exec',`${state.project}-core-1`,'app-entrypoint','php','/quality/email-capture.php',recipient],{maxBuffer:1048576,timeout:60000});
        const result=JSON.parse(stdout);assert.equal(result.run,state.run);assert.equal(result.pendingJobs,0);assert.equal(result.failedJobs,0);
        captured.push(result);fs.writeFileSync(path.join(root,'received-mail-private.json'),JSON.stringify(captured,null,2));return result;
    }
    function link(result,recipient){
        assert.equal(result.count,1);assert.equal(result.messages.length,1);const message=result.messages[0];assert.equal(message.to,recipient);assert.equal(message.subject,'Reset your Resumefolio password');
        const match=/https?:\/\/[^\s]+\/reset-password#[^\s]+/.exec(message.text);assert.ok(match);
        const url=new URL(match[0]);assert.equal(url.origin,state.urls.core);assert.equal(url.pathname,'/reset-password');assert.equal(url.search,'');
        const fragment=new URLSearchParams(url.hash.slice(1));assert.equal(fragment.get('email'),recipient);assert.match(fragment.get('token'),/^[a-f0-9]{64}$/);return url.href;
    }
    const browser=await chromium.launch({executablePath:process.env.RF_CHROMIUM||undefined});
    try{
        const context=await browser.newContext({viewport:{width:1280,height:900},reducedMotion:'reduce'}),page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
        page.on('response',async response=>{if(new URL(response.url()).pathname==='/reset-password'){let feedback={};if(response.headers()['x-inertia']){const body=await response.json().catch(()=>null);feedback={component:body?.component,mode:body?.props?.mode,errorFields:Object.keys(body?.props?.errors||{})};}diagnostic.push({method:response.request().method(),status:response.status(),...feedback});}});
        const oldSession=new Client(state.urls.core);await oldSession.login(ordinary);assert.equal((await oldSession.request('/workspace')).status,200);
        async function request(email){await page.goto(state.urls.core+'/forgot-password');await page.getByLabel('Email address',{exact:true}).fill(email);const response=page.waitForResponse(response=>response.request().method()==='POST'&&new URL(response.url()).pathname==='/forgot-password');await page.getByRole('button',{name:'Request recovery email',exact:true}).click();await response;await page.getByRole('button',{name:'Please wait…',exact:true}).waitFor({state:'hidden'});await page.getByRole('status').waitFor();return page.getByRole('status').innerText();}
        async function open(url){await page.goto(url);await page.getByLabel('New password',{exact:true}).waitFor();await page.waitForLoadState('networkidle');assert.equal(new URL(page.url()).hash,'');assert.equal(new URL(page.url()).search,'');const token=new URLSearchParams(new URL(url).hash.slice(1)).get('token');assert.ok(!await page.evaluate(token=>JSON.stringify([history.state,localStorage,sessionStorage]).includes(token),token));}
        async function fill(password,confirmation=password){await page.getByLabel('New password',{exact:true}).fill(password);await page.getByLabel('Confirm new password',{exact:true}).fill(confirmation);await page.getByRole('button',{name:'Reset password',exact:true}).click();}
        stage='real queued recovery email';const message=await request(ordinary.email);const ordinaryLink=link(await mail(ordinary.email),ordinary.email);
        stage='delivered link fragment stripping';await open(ordinaryLink);const password='Recovered synthetic! '+randomUUID();stage='password-confirmation error feedback';await fill(password,'A different synthetic passphrase!');
        await page.getByRole('alert').waitFor();await page.waitForFunction(()=>document.activeElement?.id==='auth-errors');assert.equal(await page.getByLabel('New password',{exact:true}).getAttribute('aria-invalid'),'true');
        await page.getByRole('button',{name:'Please wait…',exact:true}).waitFor({state:'hidden'});
        stage='real successful browser reset';await fill(password);await page.waitForURL('**/login');
        assert.ok([302,401].includes((await oldSession.request('/workspace')).status));
        const fresh=new Client(state.urls.core);await fresh.login({...ordinary,password});assert.equal((await fresh.request('/workspace')).status,200);
        const rejected=new Client(state.urls.core);await rejected.request('/login');const bad=await rejected.request('/login','POST',{email:ordinary.email,password:ordinary.password});assert.equal(bad.status,422);assert.ok(bad.json().errors.email);assert.ok([302,401].includes((await rejected.request('/workspace')).status));
        stage='delivered link replay refusal';await open(ordinaryLink);await fill('A replay must never replace this password!');await page.getByText('This recovery link is unavailable. Request a new link.',{exact:true}).waitFor();
        assert.equal(await page.getByRole('link',{name:'Request a new recovery link',exact:true}).getAttribute('href'),'/forgot-password');assert.equal((await fresh.request('/workspace')).status,200);
        stage='unknown recipient has the same response and no captured mail';const unknown=`missing-${state.run}@example.test`;assert.equal(await request(unknown),message);assert.equal((await mail(unknown)).count,0);
        stage='factor-enabled account recovery';assert.equal(await request(admin.email),message);const adminLink=link(await mail(admin.email),admin.email);await open(adminLink);const adminPassword='Recovered factor account! '+randomUUID();await fill(adminPassword);await page.waitForURL('**/login');
        await page.getByLabel('Email address',{exact:true}).fill(admin.email);await page.getByLabel('Password',{exact:true}).fill(adminPassword);await page.getByRole('button',{name:'Sign in',exact:true}).click();await page.waitForURL('**/two-factor-challenge');
        await page.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();await page.getByLabel('Recovery code',{exact:true}).fill(admin.recoveryCode);await page.getByRole('button',{name:'Verify sign-in',exact:true}).click();await page.waitForURL('**/workspace');
        const verified=new Client(state.urls.core);for(const cookie of await context.cookies())verified.cookies.set(cookie.name,cookie.value);
        assert.equal((await verified.request('/admin/accounts')).status,200);assert.equal(pageProps((await verified.request('/security/two-factor')).text).enabled,true);assert.deepEqual(errors,[]);
        assert.ok(!await page.evaluate(()=>JSON.stringify([localStorage,sessionStorage]).includes('token=')));
        const result={run:state.run,revision:state.activeRevision||state.revision,images:state.images,mailImage:state.mailImage,mockedRequests:false,realBrowserLaravelMySqlAndSmtp:true,capturedRecoveryMessages:2,
            checks:['ordinary encrypted queue delivers only to the scoped capture recipient','actual delivered link has the exact configured loopback origin','fragment removed before form interaction','password validation retains token for deliberate retry','successful browser reset','old session denied and new password admitted','old password denied','consumed delivered link refused','existing new-password session survives invalid replay','unknown recipient gets identical response and no email','factor-enabled account reset still requires second factor','original valid recovery code completes factor and admin receiving remains allowed'],passed:true};
        fs.writeFileSync(path.join(root,'live-email-recovery-result.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result,null,2));
    }finally{await browser.close();}
})().catch(error=>{console.error(`Live email recovery failed at ${stage}: ${error.name}; receiving metadata ${JSON.stringify(diagnostic)}`);process.exitCode=1;});
