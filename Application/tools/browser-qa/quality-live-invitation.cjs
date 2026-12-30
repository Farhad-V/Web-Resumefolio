const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFile}=require('node:child_process');
const {promisify}=require('node:util');
const {randomUUID}=require('node:crypto');
const {qualityState,Client,pageProps}=require('./quality-http.cjs');
let stage='initialize';
(async()=>{
    const {state,root,fixture}=qualityState(process.argv[2]);assert.equal(state.mailCapture,true);assert.equal(fixture.purpose,'live-administration');assert.ok(!state.project.endsWith('-restore'));
    const definition=JSON.parse(fs.readFileSync(path.join(root,'compose.json'),'utf8').replace(/^\uFEFF/,''));
    assert.deepEqual(definition.services['core-mail'].ports||[],[]);assert.deepEqual(definition.services['core-mail'].networks,['quality']);assert.equal(definition.networks.quality.internal,true);
    assert.equal(definition.services['core-mail'].image,state.mailImage);assert.equal(definition.services['core-mail'].environment.MP_SMTP_RELAY_ALL,'false');
    assert.equal(definition.services.core.environment.APP_URL,state.urls.core);assert.equal(definition.services.forge.environment.MAIL_MAILER,'array');
    const admin=fixture.users.find(user=>user.role==='admin');assert.ok(admin);
    const captured=[];
    async function mail(recipient){
        const {stdout}=await promisify(execFile)('docker',['exec',`${state.project}-core-1`,'app-entrypoint','php','/quality/email-capture.php',recipient,'invitation'],{maxBuffer:1048576,timeout:60000}).catch(error=>{
            fs.writeFileSync(path.join(root,'mail-failure-private.json'),JSON.stringify({code:error.code,stdout:error.stdout,stderr:error.stderr}));throw error;
        });
        const result=JSON.parse(stdout);assert.equal(result.run,state.run);assert.equal(result.pendingJobs,0);assert.equal(result.failedJobs,0);
        captured.push(result);fs.writeFileSync(path.join(root,'received-invitations-private.json'),JSON.stringify(captured,null,2));return result;
    }
    const browser=await chromium.launch({executablePath:process.env.RF_CHROMIUM||undefined});
    try{
        const context=await browser.newContext(),recipientContext=await browser.newContext(),page=await context.newPage(),recipient=await recipientContext.newPage(),errors=[];
        for(const target of [page,recipient])target.on('pageerror',error=>errors.push(error.name));
        stage='real administrator password and second factor';await page.goto(state.urls.core+'/login');
        await page.getByLabel('Email address',{exact:true}).fill(admin.email);await page.getByLabel('Password',{exact:true}).fill(admin.password);await page.getByRole('button',{name:'Sign in',exact:true}).click();await page.waitForURL('**/two-factor-challenge');
        await page.getByRole('button',{name:'Use a saved recovery code',exact:true}).click();await page.getByLabel('Recovery code',{exact:true}).fill(admin.recoveryCode);await page.getByRole('button',{name:'Verify sign-in',exact:true}).click();await page.waitForURL('**/workspace');
        const owner=new Client(state.urls.core);for(const cookie of await context.cookies())owner.cookies.set(cookie.name,cookie.value);
        async function invite(email){
            await page.goto(state.urls.core+'/admin/invitations');await page.getByLabel('Email address',{exact:true}).fill(email);
            const response=page.waitForResponse(response=>response.request().method()==='POST'&&new URL(response.url()).pathname==='/admin/invitations');await page.getByRole('button',{name:'Send invitation',exact:true}).click();await response;
            await page.getByRole('button',{name:'Queuing invitation…',exact:true}).waitFor({state:'hidden'});await page.getByText('Invitation queued. Delivery has not yet been confirmed.',{exact:true}).waitFor();
            await page.waitForFunction(()=>document.activeElement?.id==='invitation-status');assert.equal(await page.getByLabel('Email address',{exact:true}).inputValue(),'');
        }
        async function saved(email){const response=await owner.request('/admin/accounts');assert.equal(response.status,200);const account=pageProps(response.text).accounts.find(account=>account.email===email);assert.ok(account);return account;}
        const email=`invite-${state.run}@example.test`;
        stage='real invitation and local SMTP delivery';await invite(email);assert.equal((await saved(email)).state,'invited');
        stage='duplicate invitation validation without another queued message';const initial=await saved(email);
        await page.getByLabel('Email address',{exact:true}).fill(email);await page.getByRole('button',{name:'Send invitation',exact:true}).click();
        await page.getByText('An account already exists for this email.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='invitation-errors');
        assert.equal(await page.getByLabel('Email address',{exact:true}).getAttribute('aria-invalid'),'true');assert.equal(await page.getByLabel('Email address',{exact:true}).inputValue(),email);assert.deepEqual(await saved(email),initial);
        stage='bounded invitation queue dispatch';const message=await mail(email);assert.equal(message.count,1);assert.equal(message.messages.length,1);assert.equal(message.messages[0].to,email);assert.equal(message.messages[0].subject,'Activate your Resumefolio account');
        const match=/https?:\/\/[^\s]+\/activate#[a-f0-9]{64}/.exec(message.messages[0].text);assert.ok(match);const delivered=match[0],url=new URL(delivered);assert.equal(url.origin,state.urls.core);assert.equal(url.pathname,'/activate');assert.equal(url.search,'');
        async function open(){await recipient.goto(delivered);await recipient.getByLabel('Password',{exact:true}).waitFor();await recipient.waitForLoadState('networkidle');assert.equal(new URL(recipient.url()).hash,'');assert.ok(!await recipient.evaluate(token=>JSON.stringify([history.state,localStorage,sessionStorage]).includes(token),url.hash.slice(1)));}
        async function fill(password,confirmation=password){await recipient.getByLabel('Password',{exact:true}).fill(password);await recipient.getByLabel('Confirm password',{exact:true}).fill(confirmation);await recipient.getByRole('button',{name:'Activate account',exact:true}).click();}
        stage='delivered link and validation retry';await open();const password='Activated synthetic! '+randomUUID();await fill(password,'A different synthetic passphrase!');await recipient.getByRole('alert').waitFor();await recipient.waitForFunction(()=>document.activeElement?.id==='auth-errors');
        await recipient.getByRole('button',{name:'Please wait…',exact:true}).waitFor({state:'hidden'});assert.equal(await recipient.getByLabel('Password',{exact:true}).inputValue(),'');assert.equal(await recipient.getByLabel('Confirm password',{exact:true}).inputValue(),'');
        stage='one-use activation without automatic sign-in';await fill(password);await recipient.waitForURL('**/login');await recipient.getByText('Your account is activated. Sign in to continue.',{exact:true}).waitFor();
        const anonymous=new Client(state.urls.core);assert.ok([302,401].includes((await anonymous.request('/workspace')).status));
        const account=await saved(email);assert.equal(account.state,'active');assert.equal(account.isAdmin,false);
        stage='new recipient password sign-in';await recipient.getByLabel('Email address',{exact:true}).fill(email);await recipient.getByLabel('Password',{exact:true}).fill(password);await recipient.getByRole('button',{name:'Sign in',exact:true}).click();await recipient.waitForURL('**/workspace');
        const admitted=new Client(state.urls.core);for(const cookie of await recipientContext.cookies())admitted.cookies.set(cookie.name,cookie.value);
        assert.equal((await admitted.request('/workspace')).status,200);assert.equal((await admitted.request('/admin/accounts')).status,403);
        const workspace=pageProps((await admitted.request('/workspace')).text);assert.equal(workspace.workspace.canAdmin,false);assert.equal(workspace.workspace.forge.state,'not_entitled');
        stage='consumed delivered invitation refusal';await recipientContext.clearCookies();await open();await fill('A replay must never replace this password!');await recipient.getByText('This invitation is unavailable. Ask your administrator for help.',{exact:true}).waitFor();assert.equal((await admitted.request('/workspace')).status,200);
        const fresh=new Client(state.urls.core);await fresh.login({email,password});
        stage='disabled queued invitation is not delivered';const revoked=`revoked-${state.run}@example.test`;await invite(revoked);const pending=await saved(revoked);assert.equal(pending.state,'invited');
        await page.goto(state.urls.core+'/admin/accounts');const row=page.getByRole('listitem').filter({has:page.getByRole('heading',{name:revoked,exact:true})});
        await row.getByLabel('Account status',{exact:true}).selectOption('disabled');await row.getByRole('button',{name:'Review status change',exact:true}).click();
        await page.getByRole('checkbox',{name:'I understand this change revokes all sessions for the selected account.',exact:true}).check();await page.getByRole('button',{name:'Confirm status change',exact:true}).click();await page.locator('.security-confirmation').waitFor({state:'hidden'});
        assert.equal((await saved(revoked)).state,'disabled');assert.equal((await mail(revoked)).count,0);assert.deepEqual(errors,[]);
        const result={run:state.run,revision:state.activeRevision||state.revision,images:state.images,mailImage:state.mailImage,mockedRequests:false,realBrowserLaravelMySqlAndSmtp:true,capturedActivationMessages:1,
            checks:['administrator password plus original recovery code','duplicate invitation focuses field-linked feedback without changing the saved account or adding a delivered message','real queued invitation delivered only to isolated local capture','original delivered link uses configured loopback origin','fragment removed from URL and history before interaction','validation focuses summary and clears passwords','same delivered token survives deliberate validation retry','activation redirects to sign-in without authentication','new password signs in','active recipient has no administrator or ProjectForge access','consumed delivered invitation refused','original password and activated session survive replay','reviewed disable before queue dispatch prevents delivery'],passed:true};
        fs.writeFileSync(path.join(root,'live-invitation-result.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result,null,2));
    }finally{await browser.close();}
})().catch(error=>{console.error(`Live invitation failed at ${stage}: ${error.name}`);process.exitCode=1;});
