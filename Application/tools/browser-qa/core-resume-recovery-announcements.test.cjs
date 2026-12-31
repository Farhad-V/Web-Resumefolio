const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const {pathToFileURL}=require('node:url');
const root=path.resolve(__dirname,'../../Core'),id='11111111-1111-4111-8111-111111111111';
const items=['en','de'].map(locale=>({resumeId:id,title:'Private resume',locale,version:2,restoreUntil:'2030-02-02T12:00:00.000000Z'}));
const workspace={accountLabel:'Morgan Taylor',canAdmin:false,forge:{state:'not_entitled',url:null}};
(async()=>{
 const {createServer}=await import(pathToFileURL(require.resolve('vite',{paths:[root]})).href);
 const server=await createServer({root,configFile:path.join(root,'tests/browser/resume-trash/vite.config.mjs'),server:{host:'127.0.0.1',port:0}});let browser;
 try{
  await server.listen();browser=await chromium.launch();const page=await browser.newPage();
  const cdp=await page.context().newCDPSession(page);
  const nodes=async()=> (await cdp.send('Accessibility.getFullAXTree')).nodes.filter(n=>!n.ignored);
  for(const outcome of ['validation','conflict','network','http','success']){
   await page.goto('http://127.0.0.1:'+server.httpServer.address().port+'/tests/browser/resume-trash/?recover=1&paged=1');
   const button=page.getByRole('button',{name:'Recover draft Private resume · English',exact:true});
   assert.equal(await button.count(),1,'Recovery controls must identify the title and language without surrounding visual context');
   assert.equal(await page.getByRole('button',{name:'Recover draft Private resume · German',exact:true}).count(),1);
   let release,received,writes=0;const pending=new Promise(r=>release=r),reached=new Promise(r=>received=r);
   await page.route(`**/resumes/${id}/drafts/en/trash`,async route=>{
    writes++;assert.deepEqual(route.request().postDataJSON(),{expectedVersion:2,trashed:false,confirmed:true});received();await pending;
    if(outcome==='network')return route.abort('failed');
    if(outcome==='http')return route.fulfill({status:503,body:'Unavailable'});
    return route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ResumeTrash',props:{errors:outcome==='validation'?{confirmed:'Recovery confirmation was not accepted.'}:outcome==='conflict'?{draft:'This draft changed. Reload the saved state.'}:{},trash:{items:outcome==='success'?[]:items,previous:null,next:null},status:outcome==='success'?'Private draft recovered.':null,workspace},url:'/workspace/resumes/trash',version:null})});
   });
   await button.focus();await page.keyboard.press('Space');await reached;
   const progress=page.getByRole('status').filter({hasText:'Recovering the English draft of Private resume.'});await progress.waitFor();
   assert.equal(await page.locator('#workspace-main').getAttribute('aria-busy'),'false','Mutation progress must not sit inside a busy page-navigation subtree');
   assert.equal(await progress.getAttribute('aria-atomic'),'true');
   assert.ok(await page.getByRole('button',{name:'Recovering… Private resume · English',exact:true}).isDisabled());
   await page.keyboard.press('Enter');assert.equal(writes,1);release();
   if(outcome==='success'){
    await page.waitForFunction(()=>document.activeElement?.id==='resume-recovery-status');
    const status=(await nodes()).find(n=>n.role?.value==='status'&&n.name?.value==='Private draft recovered.');assert.ok(status,'Success focus must have a message name, not only its action link');
    assert.equal(await page.getByText('No recoverable drafts in trash.',{exact:true}).getAttribute('role'),null,'Empty state must not compete with successful recovery as a second live announcement');
    await page.keyboard.press('Tab');assert.ok(await page.getByRole('link',{name:'Open saved resumes',exact:true}).evaluate(el=>el===document.activeElement));
    let open,started;const waiting=new Promise(r=>open=r),loading=new Promise(r=>started=r);
    await page.route('**/workspace/resumes',async route=>{started();await waiting;return route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ResumeIndex',props:{errors:{},resumes:[],source:{version:1,entries:[]},workspace},url:'/workspace/resumes',version:null})});});
    await page.keyboard.press('Enter');await loading;assert.equal(await page.locator('#workspace-main').getAttribute('aria-busy'),'true','GET navigation must retain the busy page announcement contract');open();await page.getByRole('heading',{name:'Your resume drafts',exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='workspace-main');
   }else{
    await page.waitForFunction(id=>document.activeElement?.id===id,`draft-recover-${id}-en-2`);
    const feedback=(await nodes()).find(n=>n.role?.value==='alert'&&n.name?.value?.startsWith('Private resume · English '));
    assert.ok(feedback,'Focused feedback must identify the affected title and language');
    assert.match(feedback.name?.value||'',outcome==='validation'?/Recovery confirmation was not accepted/:outcome==='conflict'?/This draft changed.*Reload the current trash list/:/Could not confirm recovery.*Nothing is retried automatically/s);
    assert.equal(await page.getByRole('button',{name:'Recover draft Private resume · German',exact:true}).isEnabled(),true);
    await page.keyboard.press('Tab');assert.ok(await page.getByRole('link',{name:outcome==='validation'||outcome==='conflict'?'Reload saved state':'Check saved resumes',exact:true}).evaluate(el=>el===document.activeElement));
   }
   assert.equal(await page.getByRole('status').filter({hasText:'Recovering the English draft of Private resume.'}).count(),0);
   await page.unroute(`**/resumes/${id}/drafts/en/trash`);console.log('PASS recovery announcement contract: '+outcome);
  }
  await cdp.detach();
 }finally{if(browser)await browser.close();await server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
