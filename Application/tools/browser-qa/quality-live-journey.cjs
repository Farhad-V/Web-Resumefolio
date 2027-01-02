const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { randomUUID } = require('node:crypto');
const { qualityState, Client, pageProps } = require('./quality-http.cjs');
const { recoveryZoomContext, tabTo } = require('./recovery-native-zoom.cjs');
let stage = 'initialize';
(async () => {
    const { state, root, fixture } = qualityState(process.argv[2]);
    assert.equal(fixture.purpose, 'live-core-journey'); assert.equal(fixture.users.length, 2);
    const [user, otherUser] = fixture.users, base = state.urls.core;
    const owner = new Client(base), other = new Client(base); await owner.login(user); await other.login(otherUser);
    const browser = await chromium.launch({ executablePath: process.env.RF_CHROMIUM || undefined });
    try {
        const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
        const page = await context.newPage(), errors = []; page.on('pageerror', e => errors.push(e.message));
        stage = 'real browser login';
        await page.goto(base + '/login'); await page.getByLabel('Email address', { exact: true }).fill(user.email); await page.getByLabel('Password', { exact: true }).fill(user.password); await page.getByRole('button', { name: 'Sign in', exact: true }).click(); await page.waitForURL('**/workspace');
        stage = 'profile creation'; await page.goto(base + '/profile');
        for (const [index, text] of ['Original source A.', 'Original source B.'].entries()) {
            await page.getByRole('button', { name: 'Add professional entry', exact: true }).click(); await page.getByLabel(`Professional entry ${index + 1}`, { exact: true }).fill(text);
        }
        await page.getByRole('button', { name: 'Save private profile', exact: true }).click(); await page.getByText('Saved revision 2', { exact: true }).waitFor();
        stage = 'real profile version conflict preserves browser wording';
        const profileBefore = pageProps((await owner.request('/profile')).text).profile;
        assert.ok([302,303].includes((await owner.request('/profiles/'+profileBefore.id,'PATCH',{expectedVersion:profileBefore.version,entries:profileBefore.entries})).status));
        await page.getByLabel('Professional entry 1',{exact:true}).fill('Keep this unsaved profile wording.');await page.getByRole('button',{name:'Save private profile',exact:true}).click();
        await page.getByRole('heading',{name:'Profile was not saved',exact:true}).waitFor();await page.waitForFunction(()=>document.querySelector('.profile-errors')===document.activeElement);
        assert.equal(await page.getByLabel('Professional entry 1',{exact:true}).inputValue(),'Keep this unsaved profile wording.');assert.ok(await page.getByRole('button',{name:'Save private profile',exact:true}).isDisabled());
        assert.deepEqual(pageProps((await owner.request('/profile')).text).profile.entries,profileBefore.entries);
        stage = 'deliberate profile reload receives the saved version';page.once('dialog',dialog=>dialog.accept());await page.getByRole('link',{name:'Reload saved profile',exact:true}).click();await page.getByText('Saved revision 3',{exact:true}).waitFor();assert.equal(await page.getByLabel('Professional entry 1',{exact:true}).inputValue(),'Original source A.');
        stage = 'resume creation'; await page.goto(base + '/workspace/resumes');
        await page.getByLabel('Resume name', { exact: true }).fill('Live journey resume');
        const selections = page.getByRole('group', { name: 'Choose profile entries to copy', exact: true }).getByRole('checkbox'); await selections.nth(0).check(); await selections.nth(1).check();
        await page.getByRole('button', { name: 'Create private draft', exact: true }).click(); await page.waitForURL(/\/resumes\/[a-f0-9-]+\/drafts\/en$/);
        const draftPath = new URL(page.url()).pathname, resumeId = draftPath.split('/')[2], dePath = `/resumes/${resumeId}/drafts/de`;
        const createdRows=pageProps((await owner.request('/workspace/resumes')).text).resumes.filter(resume=>resume.title==='Live journey resume');assert.equal(createdRows.length,1);assert.equal(createdRows[0].id,resumeId);assert.deepEqual(createdRows[0].locales,['en']);
        const createdDraft=pageProps((await owner.request(draftPath)).text).draft;assert.equal(createdDraft.locale,'en');assert.deepEqual(createdDraft.entries.map(entry=>entry.text),['Original source A.','Original source B.']);
        stage = 'independent wording'; await page.getByLabel('Content', { exact: true }).fill('Independently tailored source A.'); await page.getByRole('button', { name: 'Save private draft', exact: true }).click(); await page.getByText('Saved revision 2 · EN', { exact: true }).waitFor();
        const enBefore = pageProps((await owner.request(draftPath)).text).draft; assert.equal(enBefore.version, 2);
        stage = 'separate German draft';
        await page.goto(base+'/workspace/resumes');const languageRow=page.getByRole('listitem').filter({has:page.getByRole('heading',{name:'Live journey resume',exact:true})});await languageRow.getByRole('button',{name:'Start empty German draft',exact:true}).click();await page.waitForURL(base+dePath);
        const emptyGerman=pageProps((await owner.request(dePath)).text).draft;assert.equal(emptyGerman.locale,'de');assert.deepEqual(emptyGerman.entries,[]);
        const languageRows=pageProps((await owner.request('/workspace/resumes')).text).resumes.filter(resume=>resume.title==='Live journey resume');assert.equal(languageRows.length,1);assert.equal(languageRows[0].id,resumeId);assert.deepEqual([...languageRows[0].locales].sort(),['de','en']);
        const untouchedEnglish=pageProps((await owner.request(draftPath)).text).draft;assert.equal(untouchedEnglish.version,enBefore.version);assert.deepEqual(untouchedEnglish.entries,enBefore.entries);
        const german = [{ id: randomUUID(), text: 'Independent German wording stays unchanged.' }];
        assert.ok([302, 303].includes((await owner.request(dePath, 'PATCH', { expectedVersion: 1, entries: german })).status));
        stage = 'reviewed German draft trash and recovery through the real UI';
        await page.goto(base+'/workspace/resumes');
        const trashRow=page.getByRole('listitem').filter({has:page.getByRole('heading',{name:'Live journey resume',exact:true})});
        await trashRow.locator('summary').filter({hasText:'Move German draft to trash'}).click();
        const moveGerman=trashRow.getByRole('button',{name:'Move German draft to trash',exact:true});assert.ok(await moveGerman.isDisabled());
        await trashRow.getByRole('checkbox',{name:'I confirm moving this German draft to trash.',exact:true}).check();await moveGerman.click();await page.waitForURL(base+'/workspace/resumes/trash');
        const retained=(await owner.request('/workspace/resumes/trash')).json().trash.items.filter(item=>item.resumeId===resumeId&&item.locale==='de');assert.equal(retained.length,1);assert.equal(retained[0].version,3);assert.ok(Date.parse(retained[0].restoreUntil)>Date.now());
        assert.equal((await owner.request(dePath)).status,404);assert.equal((await other.request(dePath+'/trash','PATCH',{expectedVersion:3,trashed:false,confirmed:true})).status,404);
        const zoomed=await recoveryZoomContext({viewport:{width:1280,height:900},reducedMotion:'reduce'});
        try {
            // Reuse only this journey's already authenticated browser session.
            await zoomed.context.addCookies(await context.cookies());
            const recoveryPage=await zoomed.context.newPage();recoveryPage.on('pageerror',error=>errors.push(error.message));
            await recoveryPage.goto(base+'/workspace/resumes/trash');const metrics=await zoomed.zoom(recoveryPage,4);assert.ok(Math.abs(metrics.innerWidth-320)<=1);assert.ok(await recoveryPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            await tabTo(recoveryPage,recoveryPage.getByRole('link',{name:'Skip to content',exact:true}));await recoveryPage.keyboard.press('Enter');await recoveryPage.waitForFunction(()=>document.activeElement?.id==='workspace-main');assert.equal(recoveryPage.url(),base+'/workspace/resumes/trash');
            const retainedRow=recoveryPage.getByRole('listitem').filter({has:recoveryPage.getByRole('heading',{name:'Live journey resume · German',exact:true})});await tabTo(recoveryPage,retainedRow.getByRole('button',{name:/^Recover draft /,exact:true}));await recoveryPage.keyboard.press('Space');await retainedRow.waitFor({state:'hidden'});
            await recoveryPage.getByText('Private draft recovered.',{exact:true}).waitFor();await recoveryPage.waitForFunction(()=>document.activeElement?.id==='resume-recovery-status');
            await recoveryPage.keyboard.press('Tab');assert.ok(await recoveryPage.getByRole('link',{name:'Open saved resumes',exact:true}).evaluate(el=>el===document.activeElement));await recoveryPage.keyboard.press('Enter');await recoveryPage.waitForURL(base+'/workspace/resumes');
            await tabTo(recoveryPage,recoveryPage.getByRole('link',{name:'Open German draft: Live journey resume',exact:true}));await recoveryPage.keyboard.press('Enter');await recoveryPage.waitForURL(base+dePath);
            console.log(JSON.stringify({check:'actual recovery keyboard receiving at native 400% zoom',metrics,passed:true}));
        } finally {await zoomed.context.close();}
        const recoveredGerman=pageProps((await owner.request(dePath)).text).draft;assert.equal(recoveredGerman.version,4);assert.deepEqual(recoveredGerman.entries,german);
        const englishAfterTrash=pageProps((await owner.request(draftPath)).text).draft;assert.equal(englishAfterTrash.version,enBefore.version);assert.deepEqual(englishAfterTrash.entries,enBefore.entries);
        assert.equal((await owner.request('/workspace/resumes/trash')).json().trash.items.filter(item=>item.resumeId===resumeId).length,0);
        stage = 'retained publication and viewer';
        const review = (await owner.request(draftPath + '/publication')).json().candidate;
        const publish = await owner.request(draftPath + '/publications', 'POST', { operationId: randomUUID(), reviewToken: review.reviewToken, confirmed: true, displayName: 'Synthetic Journey Owner', contactMethod: 'journey@example.test' }); assert.equal(publish.status, 201);
        const publication = publish.json().publication, publicationPath = `/resumes/${resumeId}/publications/${publication.id}`;
        const share = await owner.request(publicationPath + '/shares', 'POST', { operationId: randomUUID(), password: user.password, password_confirmation: user.password, includeFiles: false, includeYoutube: false }); assert.equal(share.status, 201);
        const viewer = new Client(base), token = new URL(share.json().share.url, base).hash.slice(1); await viewer.viewer(user, token);
        const publicBefore = (await viewer.request('/shared/view')).json().content;
        stage = 'profile revision'; await page.goto(base + '/profile');
        await page.getByLabel('Professional entry 1', { exact: true }).fill('Updated source A.'); await page.getByLabel('Professional entry 2', { exact: true }).fill('Updated source B.'); await page.getByRole('button', { name: 'Add professional entry', exact: true }).click(); await page.getByLabel('Professional entry 3', { exact: true }).fill('New source C.'); await page.getByRole('button', { name: 'Save private profile', exact: true }).click(); await page.getByText('Saved revision 4', { exact: true }).waitFor();
        stage = 'real concurrent conflict'; await page.goto(base + draftPath + '/source');
        assert.ok(await page.getByRole('checkbox', { name: 'Protected independent entry 1', exact: true }).isDisabled());
        await page.getByRole('checkbox', { name: 'Replace entry 2', exact: true }).check(); await page.getByRole('checkbox', { name: 'Add entry 3', exact: true }).check();
        assert.ok([302, 303].includes((await owner.request(draftPath, 'PATCH', { expectedVersion: 2, entries: enBefore.entries })).status));
        await page.getByRole('button', { name: 'Apply 2 selected entries', exact: true }).click(); await page.getByText('Reload the saved comparison before applying again. Nothing is retried automatically.', { exact: true }).waitFor(); assert.ok(await page.locator('button[type=submit]').isDisabled());
        stage = 'reload and actual apply'; await page.waitForFunction(() => !document.querySelector('button[type=submit]')?.textContent?.includes('Applying'));
        await page.getByRole('link', { name: 'Reload saved state', exact: true }).click(); await page.getByText('Reload the saved comparison before applying again. Nothing is retried automatically.', { exact: true }).waitFor({ state: 'hidden' }); await page.getByText('Draft revision 3 · Profile revision 4', { exact: true }).waitFor();
        await page.getByRole('checkbox', { name: 'Replace entry 2', exact: true }).check(); await page.getByRole('checkbox', { name: 'Add entry 3', exact: true }).check(); await page.getByRole('button', { name: 'Apply 2 selected entries', exact: true }).click(); await page.waitForURL(base + draftPath);
        const enAfter = pageProps((await owner.request(draftPath)).text).draft, deAfter = pageProps((await owner.request(dePath)).text).draft;
        assert.equal(enAfter.version, 4); assert.deepEqual(enAfter.entries.map(entry => entry.text), ['Independently tailored source A.', 'Updated source B.', 'New source C.']); assert.equal(deAfter.version, 4); assert.deepEqual(deAfter.entries, german);
        stage = 'publication isolation and authority';
        const historical = (await owner.request(publicationPath)).json().publication;
        assert.deepEqual(historical.snapshot.entries, enBefore.entries); assert.deepEqual((await viewer.request('/shared/view')).json().content, publicBefore);
        assert.equal((await other.request(draftPath)).status, 404); assert.equal((await other.request(publicationPath)).status, 404);
        stage = 'share revocation';
        const disabled = await owner.request(publicationPath + '/shares/' + share.json().share.id, 'PATCH', { action: 'disable', expectedGeneration: share.json().share.generation }); assert.equal(disabled.status, 200);
        assert.notEqual((await viewer.request('/shared/view')).status, 200);
        stage = 'real session revocation';
        const confirmPassword=async()=>{
            await page.goto(base+'/user/confirm-password');await page.getByLabel('Password',{exact:true}).fill(user.password);
            const [response]=await Promise.all([page.waitForResponse(response=>new URL(response.url()).pathname==='/user/confirm-password'&&response.request().method()==='POST'),page.getByRole('button',{name:'Confirm password',exact:true}).click()]);return response;
        };
        let confirmation=await confirmPassword();
        if(confirmation.status()===429){
            const wait=Number(confirmation.headers()['retry-after']);assert.ok(Number.isInteger(wait)&&wait>0&&wait<=120,'A bounded server Retry-After is required');
            console.log(`Password confirmation refused with 429; honoring ${wait}-second Retry-After before a fresh deliberate confirmation.`);await new Promise(resolve=>setTimeout(resolve,(wait+1)*1000));confirmation=await confirmPassword();
        }
        assert.ok([302,303].includes(confirmation.status()),'Password confirmation must succeed through the ordinary guarded route');await page.waitForURL('**/security/two-factor');await page.goto(base+'/account');
        await page.getByRole('button', { name: 'Revoke session', exact: true }).click(); await page.getByRole('checkbox', { name: 'I understand the selected sign-in access will be revoked.', exact: true }).check(); await page.getByRole('button', { name: 'Confirm revocation', exact: true }).click(); await page.getByText('The selected session was revoked.', { exact: true }).waitFor();
        assert.ok([302, 401].includes((await owner.request('/account')).status)); assert.equal(new URL(page.url()).pathname, '/account'); assert.deepEqual(errors, []);
        const result = { run: state.run, revision: state.activeRevision || state.revision, images: state.images, mockedRequests: false, realBrowserAndLaravelMySql: true, checks: ['profile save', 'real profile version conflict preserves unsaved browser wording and saved server entries', 'deliberate profile reload receives latest saved version', 'one confirmed resume creation with exact title, language and explicitly copied entries', 'independent override', 'other-language UI creates an empty German draft under the same resume without changing English wording or revision', 'publication/share', 'concurrent version refusal', 'reload and selected source apply', 'independent and other-language preservation', 'retained publication/view preservation', 'cross-owner denials', 'viewer denial after share disable', 'deliberate real session revocation'], passed: true };
        result.checks.push('explicit real UI trash confirmation and recovery preserve German wording, English revision and owner-only authority');
        result.checks.push('native Chromium 400% zoom, keyboard recovery, focused success and keyboard receiving of the recovered draft');
        fs.writeFileSync(path.join(root, 'live-journey-result.json'), JSON.stringify(result, null, 2)); console.log(JSON.stringify(result, null, 2));
    } finally { await browser.close(); }
})().catch(error => { console.error(`Live journey failed at ${stage}: ${error.name}: ${String(error.message).slice(0, 250)}`); process.exitCode = 1; });
