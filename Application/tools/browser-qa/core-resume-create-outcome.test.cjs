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
    const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));const name=page.getByLabel('Resume name',{exact:true}),button=page.getByRole('button',{name:'Create private draft',exact:true});let writes=0;
    async function open(){await page.goto(base+fixture+'?create=1');await name.fill('A deliberate German draft');await page.getByRole('combobox',{name:/Content language/}).selectOption('de');await page.getByRole('group',{name:'Choose profile entries to copy',exact:true}).getByRole('checkbox').check();}
    const expected={title:'A deliberate German draft',locale:'de',expectedSourceVersion:1,selectedEntryIds:['00000000-0000-4000-8000-000000000065']};
    for(const failure of ['network','http']){
     await open();await page.route('**/resumes',route=>{writes++;assert.deepEqual(route.request().postDataJSON(),expected);return failure==='network'?route.abort('failed'):route.fulfill({status:503,body:'Unavailable'});});await button.click();await page.getByText('Could not confirm the response',{exact:true}).waitFor();
     assert.ok(await button.isDisabled(),'An uncertain creation must not permit a second resume POST');await page.getByText('Could not confirm whether your resume was created.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='resume-create-errors');assert.equal(await name.inputValue(),expected.title);assert.ok(await name.isDisabled());assert.equal(await page.getByRole('combobox',{name:/Content language/}).inputValue(),'de');assert.equal(await page.getByRole('link',{name:'Check saved resumes',exact:true}).getAttribute('href'),'/workspace/resumes');
     await page.locator('#new-resume').locator('..').locator('form').evaluate(form=>form.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));assert.equal(writes,failure==='network'?1:2);
     const axe=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(axe.violations.map(v=>v.id),[]);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     if(process.env.RF_LIBRARY_SHOTS&&failure==='network'){fs.mkdirSync(process.env.RF_LIBRARY_SHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.RF_LIBRARY_SHOTS,`resume-create-${engine}-${width}-${theme}.png`),fullPage:true});}await page.unroute('**/resumes');
    }
    await open();let release,received;const pending=new Promise(r=>{release=r;}),reached=new Promise(r=>{received=r;});await page.route('**/resumes',async route=>{writes++;received();await pending;await route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ResumeIndex',props:{errors:{title:'Review this resume name.'},resumes:[],source:{version:1,entries:[{id:expected.selectedEntryIds[0],text:'Synthetic profile entry to copy.'}]},workspace:{accountLabel:'Morgan Taylor',canAdmin:false,forge:{state:'not_entitled',url:null}}},url:'/workspace/resumes',version:null})});});
    await button.click();await reached;assert.ok(await name.isDisabled());release();await page.getByText('Review this resume name.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='resume-create-errors');assert.equal(await name.getAttribute('aria-invalid'),'true');assert.ok(await name.isEnabled());assert.equal(await name.inputValue(),expected.title);assert.equal(writes,3);assert.deepEqual(errors,[]);
    console.log(`PASS resume creation ${engine} ${width}px ${theme}: exact selection payload, network/HTTP duplicate lock, preserved choices, focused receiving guidance and pending/validation correction`);
   }finally{await context.close();}
  }
 }finally{if(browser)await browser.close();await server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
