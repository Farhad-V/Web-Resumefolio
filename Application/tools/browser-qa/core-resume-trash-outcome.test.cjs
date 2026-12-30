const {chromium,firefox,webkit}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs');
const {pathToFileURL}=require('node:url');
const root=path.resolve(__dirname,'../../Core'),fixture='/tests/browser/resume-library/';
(async()=>{
 const {createServer}=await import(pathToFileURL(require.resolve('vite',{paths:[root]})).href);
 const server=await createServer({root,configFile:path.join(root,fixture,'vite.config.mjs'),server:{host:'127.0.0.1',port:0}});let browser;
 try{
  await server.listen();const base='http://127.0.0.1:'+server.httpServer.address().port,engine=process.env.RF_LIBRARY_ENGINE||'chromium';browser=await({chromium,firefox,webkit}[engine]).launch(engine==='chromium'?{executablePath:process.env.RF_CHROMIUM||undefined}:{});
  for(const width of [1280,390,320])for(const theme of ['light','dark']){
   const context=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce'});
   try{
    await context.addInitScript(theme=>{const apply=()=>{if(document.documentElement)document.documentElement.dataset.theme=theme;};apply();document.addEventListener('DOMContentLoaded',apply,{once:true});},theme);
    const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
    const cases=[{failure:'network',title:'Zürich — Product designer',id:'00000000-0000-4000-8000-000000000001',locale:'en',language:'English'},{failure:'http',title:'Berlin — Research',id:'00000000-0000-4000-8000-000000000003',locale:'de',language:'German'}];
    for(const item of cases){
     await page.goto(base+fixture+'?trash=1');const row=page.getByRole('listitem').filter({has:page.getByRole('heading',{name:item.title,exact:true})}),details=row.locator('details').filter({has:page.locator('summary').filter({hasText:`Move ${item.language} draft to trash`})});await details.locator('summary').click();
     const button=details.getByRole('button',{name:`Move ${item.language} draft to trash`,exact:true}),confirm=details.getByRole('checkbox');let writes=0;
     await page.route(`**/resumes/${item.id}/drafts/${item.locale}/trash`,route=>{writes++;assert.equal(route.request().method(),'PATCH');assert.deepEqual(route.request().postDataJSON(),{expectedVersion:1,trashed:true,confirmed:true});return item.failure==='network'?route.abort('failed'):route.fulfill({status:503,body:'Unavailable'});});
     assert.ok(await button.isDisabled());await confirm.check();await button.click();await page.getByText('Could not confirm the response',{exact:true}).waitFor();assert.ok(await button.isDisabled(),'An unconfirmed trash move must not permit another PATCH');assert.ok(await confirm.isDisabled());
     await details.getByText(`Could not confirm whether the ${item.language} draft moved to trash.`,{exact:true}).waitFor();await page.waitForFunction(id=>document.activeElement?.id===id,`draft-trash-${item.id}-${item.locale}-1`);assert.equal(await details.getByRole('link',{name:'Check saved resumes',exact:true}).getAttribute('href'),'/workspace/resumes');
     assert.ok(await row.getByRole('button',{name:/Start empty/}).isEnabled());assert.ok(await page.getByRole('button',{name:'Create private draft',exact:true}).isEnabled());assert.equal(await page.locator('#resume-create-errors').count(),0);
     await details.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);
     const search=page.getByLabel('Search resume names',{exact:true});await search.fill('no matching trash row');await row.waitFor({state:'hidden'});await search.fill('');await button.waitFor();assert.ok(await button.isDisabled(),'Filtering must retain an unconfirmed trash move');await details.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);
     const axe=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(axe.violations.map(v=>v.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     if(process.env.RF_LIBRARY_SHOTS&&item.failure==='network'){fs.mkdirSync(process.env.RF_LIBRARY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_LIBRARY_SHOTS,`trash-${engine}-${width}-${theme}.png`),fullPage:true});}await page.unroute(`**/resumes/${item.id}/drafts/${item.locale}/trash`);
    }
    await page.goto(base+fixture+'?trash=1');const item=cases[0],row=page.getByRole('listitem').filter({has:page.getByRole('heading',{name:item.title,exact:true})}),details=row.locator('details');await details.locator('summary').click();let writes=0,release,received;const pending=new Promise(r=>release=r),reached=new Promise(r=>received=r);
    await page.route(`**/resumes/${item.id}/drafts/en/trash`,async route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{expectedVersion:1,trashed:true,confirmed:true});received();await pending;await route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ResumeIndex',props:{errors:{draft:'This draft changed. Reload saved state before moving it.'},resumes:[{id:item.id,title:item.title,locales:['en'],drafts:[{locale:'en',version:1,canTrash:true}]}],source:{version:1,entries:[]},workspace:{accountLabel:'Morgan Taylor',canAdmin:false,forge:{state:'not_entitled',url:null}}},url:'/workspace/resumes',version:null})});});
    await details.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,0,'Programmatic submit without confirmation must not send a PATCH');await details.getByRole('checkbox').check();await details.getByRole('button',{name:'Move English draft to trash',exact:true}).click();await reached;assert.ok(await details.getByRole('button',{name:'Moving to trash…',exact:true}).isDisabled());assert.ok(await details.getByRole('checkbox').isDisabled());await details.locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,1);release();await details.getByText('This draft changed. Reload saved state before moving it.',{exact:true}).waitFor();await page.waitForFunction(id=>document.activeElement?.id===id,`draft-trash-${item.id}-en-1`);assert.ok(await details.getByRole('checkbox').isChecked());assert.ok(await details.getByRole('button',{name:'Move English draft to trash',exact:true}).isEnabled());assert.deepEqual(errors,[]);
    console.log(`PASS trash ${engine} ${width}px ${theme}: EN/DE payload, network/HTTP lock, filter persistence, form isolation, explicit consent, pending duplicate lock and focused validation`);
   }finally{await context.close();}
  }
 }finally{if(browser)await browser.close();await server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
