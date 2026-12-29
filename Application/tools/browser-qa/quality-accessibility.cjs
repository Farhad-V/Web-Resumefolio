const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { chromium, firefox, webkit } = require('playwright');
const AxeBuilder = require('@axe-core/playwright').default;
const { qualityState, Client } = require('./quality-http.cjs');

(async () => {
    const { state, root, fixture } = qualityState(process.argv[2]);
    const user = fixture.users[0], owner = new Client(state.urls.core), viewer = new Client(state.urls.core);
    await owner.login(user); await viewer.viewer(user,user.resumes[0].views.en.shareToken);
    const results=[];
    const routes=[['workspace','/workspace'],['resumes','/workspace/resumes'],['editor',`/resumes/${user.resumes[0].id}/drafts/en`],['source',`/resumes/${user.resumes[0].id}/drafts/en/source`],['media','/workspace/media'],['applications','/workspace/applications'],['account','/account']];
    function cookies(client) { return [...client.cookies].map(([name,value])=>({name,value,url:client.base})); }
    const details = items => items.map(item=>({id:item.id,impact:item.impact,help:item.help,helpUrl:item.helpUrl,targets:item.nodes.map(node=>node.target)}));
    for (const [engine,type] of Object.entries({chromium,firefox,webkit})) {
        const browser=await type.launch({...(engine==='chromium'&&process.env.RF_CHROMIUM?{executablePath:process.env.RF_CHROMIUM}:{})});
        try {
            for(const width of [1280,390,320]) for(const theme of ['light','dark']) {
                const context=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce'});
                await context.addCookies(cookies(owner));
                await context.addInitScript(theme=>{localStorage.setItem('resumefolio-core-theme',theme);localStorage.setItem('resumefolio-forge-theme',theme);},theme);
                const page=await context.newPage(); const errors=[];page.on('pageerror',error=>errors.push(error.message));
                async function scan(name,url) {
                    await page.goto(url); await page.waitForLoadState('networkidle');
                    await page.locator('h1').first().waitFor();
                    const analysis=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']).analyze();
                    const reflow=await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1);
                    const row={engine,version:browser.version(),width,theme,page:name,violations:details(analysis.violations),incomplete:details(analysis.incomplete),reflow,errors:[...errors]};
                    if(width===1280 && ['workspace','forge-entry'].includes(name)) {
                        let skip=false;
                        for(let i=0;i<20;i++) {await page.keyboard.press('Tab');if(await page.getByRole('link',{name:'Skip to content',exact:true}).evaluate(el=>el===document.activeElement)){skip=true;break;}}
                        if(skip)await page.keyboard.press('Enter');
                        const target=name==='workspace'?'#workspace-main':'#forge-main';
                        if(skip)await page.waitForFunction(target=>document.querySelector(target)===document.activeElement,target,{timeout:2000}).catch(()=>{});
                        row.skipLink=skip&&await page.locator(target).evaluate(el=>el===document.activeElement);
                    }
                    if(width===1280) {
                        // Desktop browser zoom halves its CSS viewport. CSS zoom on
                        // the root does not update media queries and is a different test.
                        await page.setViewportSize({width:640,height:450});
                        row.zoom200EquivalentReflow=await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1);
                        await page.setViewportSize({width,height:900});
                    }
                    results.push(row);
                    fs.writeFileSync(path.join(root,'accessibility-result.json'),JSON.stringify({run:state.run,revision:state.activeRevision||state.candidateRevision||state.revision,images:state.images,scope:'actual local Core pages and Forge entry; axe plus keyboard/reflow; 200% zoom-equivalent CSS viewport, not a native browser zoom or screen-reader claim',results},null,2));
                    console.log(`${engine} ${width}px ${theme} ${name}: ${row.violations.length} violations; reflow ${reflow}`);
                }
                for(const [name,url] of routes)await scan(name,state.urls.core+url);
                await scan('forge-entry',state.urls.forge+'/');
                await context.clearCookies();await context.addCookies(cookies(viewer));
                await scan('shared-view',state.urls.core+'/shared/view');
                await context.clearCookies();
                await scan('login',state.urls.core+'/login');
                await context.close();
            }
        } finally {await browser.close();}
    }
    const failed=results.filter(row=>row.violations.length||!row.reflow||row.errors.length||row.skipLink===false||row.zoom200EquivalentReflow===false);
    console.log(`Accessibility: ${results.length} rendered states, ${failed.length} states with findings. Incomplete axe rules remain manual-review items.`);
    if(failed.length)process.exitCode=1;
})().catch(error=>{console.error(`Accessibility check failed: ${error.name}: ${error.message}`);process.exitCode=1;});
