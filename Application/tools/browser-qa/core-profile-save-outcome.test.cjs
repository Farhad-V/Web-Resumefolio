const {chromium,firefox,webkit}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs');
const {pathToFileURL}=require('node:url');
const root=path.resolve(__dirname,'../../Core'),fixture='/tests/browser/private-profile/',id='11111111-1111-4111-8111-111111111111';
(async()=>{
    const {createServer}=await import(pathToFileURL(require.resolve('vite',{paths:[root]})).href);
    const server=await createServer({root,configFile:path.join(root,fixture,'vite.config.mjs'),server:{host:'127.0.0.1',port:0}});let browser;
    try{
        await server.listen();const base='http://127.0.0.1:'+server.httpServer.address().port;
        const engine=process.env.RF_PROFILE_ENGINE||'chromium';browser=await({chromium,firefox,webkit}[engine]).launch(engine==='chromium'?{executablePath:process.env.RF_CHROMIUM||undefined}:{});
        for(const width of [1280,390,320])for(const theme of ['light','dark']){
            const context=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce'});
            try{
                await context.addInitScript(theme=>{const apply=()=>{if(document.documentElement)document.documentElement.dataset.theme=theme;};apply();document.addEventListener('DOMContentLoaded',apply,{once:true});},theme);
                const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
                for(const failure of ['network','http']){
                    let writes=0,reads=0;await page.goto(base+fixture);await page.getByText('Saved revision 1',{exact:true}).waitFor();
                    await page.route('**/profiles/**',route=>{
                        if(route.request().method()==='PATCH'){writes++;const data=route.request().postDataJSON();assert.equal(data.expectedVersion,1);assert.deepEqual(Object.keys(data).sort(),['entries','expectedVersion']);assert.equal(data.entries[0].text,'Keep my unsaved wording — Köln.');return failure==='network'?route.abort('failed'):route.fulfill({status:503,body:'Unavailable'});}
                        reads++;assert.equal(route.request().method(),'GET');return route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'PrivateProfile',props:{errors:{},profile:{id,version:2,entries:[{id:'22222222-2222-4222-8222-222222222222',text:'Saved by server.'}]},workspace:{accountLabel:'Morgan Taylor',canAdmin:false,forge:{state:'not_entitled',url:null}}},url:'/profiles/'+id,version:null})});
                    });
                    const first=page.getByLabel('Professional entry 1',{exact:true}),save=page.getByRole('button',{name:'Save private profile',exact:true});await first.fill('Keep my unsaved wording — Köln.');await save.click();await page.getByText('Could not confirm the response',{exact:true}).waitFor();
                    assert.ok(await save.isDisabled(),'An uncertain save must not permit another PATCH');await page.getByRole('heading',{name:'Save could not be confirmed',exact:true}).waitFor();await page.waitForFunction(()=>document.querySelector('.profile-errors')===document.activeElement);
                    assert.equal(await first.inputValue(),'Keep my unsaved wording — Köln.');assert.equal(await page.getByText('Save status unknown',{exact:true}).count(),1);
                    const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(analysis.violations.map(item=>item.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    if(process.env.RF_PROFILE_SHOTS&&failure==='network'){fs.mkdirSync(process.env.RF_PROFILE_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_PROFILE_SHOTS,`profile-outcome-${engine}-${width}-${theme}.png`),fullPage:true});}
                    await first.fill('Keep editing locally after uncertainty.');assert.ok(await save.isDisabled());await page.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);
                    const reload=page.getByRole('link',{name:'Reload saved profile',exact:true});assert.equal(await reload.getAttribute('href'),'/profiles/'+id);page.once('dialog',dialog=>{assert.match(dialog.message(),/unknown/);return dialog.dismiss();});await reload.click();assert.equal(reads,0);assert.equal(await first.inputValue(),'Keep editing locally after uncertainty.');
                    page.once('dialog',dialog=>{assert.match(dialog.message(),/unknown/);return dialog.accept();});await reload.click();await page.getByText('Saved revision 2',{exact:true}).waitFor();assert.equal(reads,1);assert.equal(writes,1);assert.equal(await first.inputValue(),'Saved by server.');assert.equal(await page.locator('.profile-errors').count(),0);
                    await first.fill('A new edit after checking saved state.');assert.ok(await save.isEnabled());await first.fill('Saved by server.');await page.getByText('Saved revision 2',{exact:true}).waitFor();await page.unroute('**/profiles/**');
                }
                assert.deepEqual(errors,[]);console.log(`PASS profile save outcome ${engine} ${width}px ${theme}: network/HTTP lock, retained editable draft, exact payload, focus, no duplicate, deliberate cancel/reload and fresh-version editing`);
            }finally{await context.close();}
        }
    }finally{if(browser)await browser.close();await server.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
