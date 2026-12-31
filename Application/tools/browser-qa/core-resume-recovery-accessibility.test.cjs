const {chromium,firefox,webkit}=require('playwright');
const AxeBuilder=require('@axe-core/playwright').default;
const assert=require('node:assert/strict');
const path=require('node:path'),fs=require('node:fs');
const {pathToFileURL}=require('node:url');
const {recoveryZoomContext,tabTo}=require('./recovery-native-zoom.cjs');
const root=path.resolve(__dirname,'../../Core'),fixture='/tests/browser/resume-trash/',id='11111111-1111-4111-8111-111111111111';
const workspace={accountLabel:'Morgan Taylor',canAdmin:false,forge:{state:'not_entitled',url:null}};
const items=['en','de'].map(locale=>({resumeId:id,title:'Private resume',locale,version:2,restoreUntil:'2030-02-02T12:00:00.000000Z'}));
const owned=page=>page.getByRole('listitem').filter({has:page.getByRole('heading',{name:'Private resume · English',exact:true})});
const reply=(route,errors={},saved=items,status)=>route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ResumeTrash',props:{errors,trash:{items:saved,previous:null,next:null},status,workspace},url:'/workspace/resumes/trash',version:null})});
async function visibleFocus(locator){
    // Let keyboard-initiated native scrolling finish; do not scroll or focus for it.
    const observation=await locator.page().evaluateHandle(()=>({last:'',frames:0}));
    try {
        await locator.page().waitForFunction(({el,state})=>{
            const r=el.getBoundingClientRect(),control=el.matches('a,button,input,summary');
            const visible=el===document.activeElement&&r.left>=-1&&r.right<=innerWidth+1&&(control?r.top>=-1&&r.bottom<=innerHeight+1:r.bottom>0&&r.top<innerHeight);
            const signature=[r.top,r.right,r.bottom,r.left,scrollX,scrollY].join('/');
            state.frames=visible&&state.last===signature?state.frames+1:0;state.last=signature;
            return visible&&state.frames>=3;
        },{el:await locator.elementHandle(),state:observation},{timeout:5000,polling:'raf'});
    }catch(error){
        const geometry=await locator.evaluate(el=>({tag:el.tagName,text:el.textContent,focused:el===document.activeElement,rect:el.getBoundingClientRect().toJSON(),innerWidth,innerHeight,scrollY,devicePixelRatio,visualTop:visualViewport.offsetTop,documentFocus:document.hasFocus(),visibility:document.visibilityState,clientHeight:document.documentElement.clientHeight,scrollHeight:document.scrollingElement.scrollHeight,trace:globalThis.__recoveryKeyboardTrace}));
        throw new Error(`Keyboard focus did not become visible: ${JSON.stringify(geometry)}`,{cause:error});
    }finally{await observation.dispose();}
    // Firefox reports 1.8px for the authored 2px feedback outline in this matrix.
    const result=await locator.evaluate(el=>{const r=el.getBoundingClientRect(),s=getComputedStyle(el),control=el.matches('a,button,input,summary');return{id:el.id,tag:el.tagName,text:el.textContent,rect:r.toJSON(),innerWidth,innerHeight,scrollY,visualTop:visualViewport.offsetTop,focused:el===document.activeElement,visible:r.left>=-1&&r.right<=innerWidth+1&&(control?r.top>=-1&&r.bottom<=innerHeight+1:r.bottom>0&&r.top<innerHeight),outline:s.outlineStyle!=='none'&&parseFloat(s.outlineWidth)>=1.5,outlineStyle:s.outlineStyle,outlineWidth:s.outlineWidth,focusVisible:el.matches(':focus-visible')};});
    if(!result.visible&&process.env.RF_RECOVERY_NATIVE_ZOOM==='1'){
        const client=await locator.page().context().newCDPSession(locator.page());
        try{const {data}=await client.send('Page.captureScreenshot',{format:'png',fromSurface:true,captureBeyondViewport:false});fs.mkdirSync(path.resolve('.local'),{recursive:true});fs.writeFileSync(path.resolve('.local/recovery-native-focus-failure.png'),Buffer.from(data,'base64'));}finally{await client.detach();}
    }
    assert.ok(result.focused&&result.visible&&result.outline,JSON.stringify(result));
}
(async()=>{
 const {createServer}=await import(pathToFileURL(require.resolve('vite',{paths:[root]})).href);
 const server=await createServer({root,configFile:path.join(root,fixture,'vite.config.mjs'),server:{host:'127.0.0.1',port:0}});let browser;
 try{
  await server.listen();const base='http://127.0.0.1:'+server.httpServer.address().port,engine=process.env.RF_LIBRARY_ENGINE||'chromium',native=process.env.RF_RECOVERY_NATIVE_ZOOM==='1';
  if(!native)browser=await({chromium,firefox,webkit}[engine]).launch(engine==='chromium'?{executablePath:process.env.RF_CHROMIUM||undefined}:{});
  for(const size of native?[1,2,4]:[1280,640,320])for(const theme of ['light','dark']){
   const zoomed=native?await recoveryZoomContext({viewport:{width:1280,height:900},reducedMotion:'reduce'}):null;
   const context=zoomed?zoomed.context:await browser.newContext({viewport:{width:size,height:900},reducedMotion:'reduce'});
   try{
    if(native&&size===4)await context.addInitScript(()=>{
        globalThis.__recoveryKeyboardTrace=[];
        const record=(kind,el)=>globalThis.__recoveryKeyboardTrace.push({kind,text:el.textContent?.slice(0,100),focused:el===document.activeElement,focusVisible:el.matches(':focus-visible'),rect:el.getBoundingClientRect().toJSON(),scrollY,clientHeight:document.documentElement.clientHeight,scrollHeight:document.scrollingElement.scrollHeight,hasFocus:document.hasFocus(),visibility:document.visibilityState});
        document.addEventListener('focusin',event=>record('focus',event.target),true);
        const original=Element.prototype.scrollIntoView;
        Element.prototype.scrollIntoView=function(...args){record('scroll-before',this);const result=original.apply(this,args);record('scroll-after',this);return result;};
    });
    await context.addInitScript(theme=>{const apply=()=>{if(document.documentElement)document.documentElement.dataset.theme=theme;};apply();document.addEventListener('DOMContentLoaded',apply,{once:true});},theme);
    const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
    await page.goto(base+fixture+'?recover=1&paged=1');
    const metrics=zoomed?await zoomed.zoom(page,size):await page.evaluate(()=>({innerWidth,innerHeight,devicePixelRatio,visualScale:visualViewport.scale}));
    if(native)assert.ok(Math.abs(metrics.innerWidth-1280/size)<=1,'Native zoom must change the CSS viewport');
    const skip=page.getByRole('link',{name:'Skip to content',exact:true});await tabTo(page,skip);await visibleFocus(skip);await page.keyboard.press('Enter');await page.waitForFunction(()=>document.activeElement?.id==='workspace-main');
    const button=owned(page).getByRole('button',{name:'Recover draft',exact:true});await tabTo(page,button);await visibleFocus(button);
    await page.keyboard.press('Shift+Tab');const back=page.getByRole('link',{name:'All resume drafts',exact:true});assert.ok(await back.evaluate(el=>el===document.activeElement),await page.evaluate(()=>document.activeElement?.outerHTML));await visibleFocus(back);await page.keyboard.press('Tab');assert.ok(await button.evaluate(el=>el===document.activeElement));
    const previous=page.getByRole('link',{name:'Previous drafts',exact:true}),more=page.getByRole('link',{name:'More drafts',exact:true});await tabTo(page,previous);await visibleFocus(previous);await page.keyboard.press('Tab');assert.ok(await more.evaluate(el=>el===document.activeElement));await visibleFocus(more);await page.keyboard.press('Shift+Tab');assert.ok(await previous.evaluate(el=>el===document.activeElement));await page.keyboard.press('Shift+Tab');await page.keyboard.press('Shift+Tab');assert.ok(await button.evaluate(el=>el===document.activeElement));
    let writes=0,release,received;const pending=new Promise(r=>release=r),reached=new Promise(r=>received=r);
    await page.route(`**/resumes/${id}/drafts/en/trash`,async route=>{writes++;assert.deepEqual(route.request().postDataJSON(),{expectedVersion:2,trashed:false,confirmed:true});received();await pending;await reply(route,{confirmed:'Recovery confirmation was not accepted.'});});
    await page.keyboard.press('Space');await reached;await page.keyboard.press('Enter');assert.equal(writes,1);release();await owned(page).getByText('Recovery confirmation was not accepted.',{exact:true}).waitFor();await page.waitForFunction(id=>document.activeElement?.id===id,`draft-recover-${id}-en-2`);await visibleFocus(page.locator(`[id="draft-recover-${id}-en-2"]`));
    await tabTo(page,owned(page).getByRole('link',{name:'Reload saved state',exact:true}));await visibleFocus(owned(page).getByRole('link',{name:'Reload saved state',exact:true}));await page.unroute(`**/resumes/${id}/drafts/en/trash`);
    for(const outcome of ['conflict','network','http']){
     await page.goto(base+fixture+'?recover=1&paged=1');if(zoomed)await zoomed.zoom(page,size);let attempts=0;
     await page.route(`**/resumes/${id}/drafts/en/trash`,route=>{attempts++;return outcome==='conflict'?reply(route,{draft:'This draft changed. Reload the saved state.'},[{...items[0],version:3},items[1]]):outcome==='network'?route.abort('failed'):route.fulfill({status:503,body:'Unavailable'});});
     await tabTo(page,owned(page).getByRole('button',{name:'Recover draft',exact:true}));await page.keyboard.press('Enter');await owned(page).getByText(outcome==='conflict'?'This draft changed. Reload the saved state.':'Could not confirm recovery of the English draft.',{exact:true}).waitFor();await page.waitForFunction(id=>document.activeElement?.id===id,`draft-recover-${id}-en-2`);await visibleFocus(page.locator(`[id="draft-recover-${id}-en-2"]`));assert.ok(await owned(page).getByRole('button',{name:'Recover draft',exact:true}).isDisabled());await page.keyboard.press('Enter');assert.equal(attempts,1);
     const next=owned(page).getByRole('link',{name:outcome==='conflict'?'Reload saved state':'Check saved resumes',exact:true});await page.keyboard.press('Tab');assert.ok(await next.evaluate(el=>el===document.activeElement));await visibleFocus(next);if(outcome!=='conflict'){await page.keyboard.press('Tab');const check=owned(page).getByRole('link',{name:'Check draft trash',exact:true});assert.ok(await check.evaluate(el=>el===document.activeElement));await visibleFocus(check);await page.keyboard.press('Shift+Tab');assert.ok(await next.evaluate(el=>el===document.activeElement));}
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.unroute(`**/resumes/${id}/drafts/en/trash`);
    }
    await page.goto(base+fixture+'?recover=1&paged=1');if(zoomed)await zoomed.zoom(page,size);
    await page.route(`**/resumes/${id}/drafts/en/trash`,route=>reply(route,{},[items[1]],'Private draft recovered.'));await tabTo(page,owned(page).getByRole('button',{name:'Recover draft',exact:true}));await page.keyboard.press('Enter');await page.getByText('Private draft recovered.',{exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='resume-recovery-status');await visibleFocus(page.locator('#resume-recovery-status'));await page.keyboard.press('Tab');const saved=page.getByRole('link',{name:'Open saved resumes',exact:true});assert.ok(await saved.evaluate(el=>el===document.activeElement));await visibleFocus(saved);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Recovery must reflow without horizontal scrolling');const axe=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();assert.deepEqual(axe.violations.map(v=>v.id),[]);assert.deepEqual(errors,[]);
    if(process.env.RF_LIBRARY_SHOTS){
        fs.mkdirSync(process.env.RF_LIBRARY_SHOTS,{recursive:true});
        const file=path.join(process.env.RF_LIBRARY_SHOTS,`recovery-keyboard-${native?'native':engine}-${size}-${theme}.png`);
        if(native){
            // Avoid Playwright's CSS-coordinate clip at native browser zoom.
            const client=await context.newCDPSession(page);
            try {
                await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                const {data}=await client.send('Page.captureScreenshot',{format:'png',fromSurface:true,captureBeyondViewport:false});
                const shot=Buffer.from(data,'base64');assert.equal(shot.readUInt32BE(16),1280);assert.equal(shot.readUInt32BE(20),900);fs.writeFileSync(file,shot);
            }finally{await client.detach();}
        }else await page.screenshot({path:file,fullPage:true});
    }
    await page.route('**/workspace/resumes',route=>route.fulfill({status:200,headers:{'content-type':'application/json','x-inertia':'true'},body:JSON.stringify({component:'ResumeIndex',props:{errors:{},resumes:[],source:{version:1,entries:[]},workspace},url:'/workspace/resumes',version:null})}));await page.keyboard.press('Enter');await page.getByRole('heading',{name:'Your resume drafts',exact:true}).waitFor();await page.waitForFunction(()=>document.activeElement?.id==='workspace-main');
    console.log(JSON.stringify({passed:true,engine:native?'chromium-native-zoom':engine,size,theme,metrics,checks:['Tab/Shift-Tab reachability','skip link','Enter/Space recovery','pending duplicate','paged validation/conflict/uncertain focus','paged success focus','saved-link focus and receiving','reflow','axe']}));
   }finally{await context.close();}
  }
 }finally{if(browser)await browser.close();await server.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
