const {chromium}=require('playwright');
const path=require('node:path');
const assert=require('node:assert/strict');

async function recoveryZoomContext(options={}) {
    const extension=path.join(__dirname,'recovery-zoom-extension');
    const requested=options.viewport||{width:1280,height:900};
    const context=await chromium.launchPersistentContext('',{
        ...options,channel:'chromium',headless:true,viewport:null,
        args:[`--window-size=${requested.width},${requested.height}`,`--disable-extensions-except=${extension}`,`--load-extension=${extension}`],
    });
    try {
        // Resize a real browser window, not a CDP emulated device viewport.
        // Window decorations differ between local Windows and the Linux runner.
        const initial=context.pages()[0]||await context.newPage();
        const windowClient=await context.newCDPSession(initial);
        try {
            const before=await initial.evaluate(()=>({width:innerWidth,height:innerHeight}));
            const {windowId,bounds}=await windowClient.send('Browser.getWindowForTarget');
            await windowClient.send('Browser.setWindowBounds',{windowId,bounds:{width:bounds.width+requested.width-before.width,height:bounds.height+requested.height-before.height}});
            await initial.waitForFunction(({width,height})=>innerWidth===width&&innerHeight===height,requested);
        } finally {await windowClient.detach();}
        const worker=context.serviceWorkers()[0]||await context.waitForEvent('serviceworker');
        return {context,async zoom(page,factor) {
            assert.ok([1,2,4].includes(factor));
            assert.match(page.url(),/^http:\/\/127\.0\.0\.1:[0-9]+\//);
            const actual=await worker.evaluate(async({url,factor})=>{
                const tab=(await chrome.tabs.query({})).find(tab=>tab.url===url);
                if(!tab)throw Error('Only the exact local QA tab may be zoomed');
                await chrome.tabs.setZoomSettings(tab.id,{mode:'automatic',scope:'per-tab'});
                await chrome.tabs.setZoom(tab.id,factor);
                return chrome.tabs.getZoom(tab.id);
            },{url:page.url(),factor});
            assert.ok(Math.abs(actual-factor)<0.000001,'The browser must report the requested native zoom factor');
            await page.waitForFunction(factor=>Math.abs(devicePixelRatio-factor)<0.02&&visualViewport.scale===1,factor);
            return page.evaluate(()=>({innerWidth,innerHeight,devicePixelRatio,visualScale:visualViewport.scale}));
        }};
    } catch(error) {await context.close();throw error;}
}

async function tabTo(page,locator) {
    for(let n=0;n<45;n++) {
        await page.keyboard.press('Tab');
        if(await locator.evaluate(el=>el===document.activeElement))return;
    }
    assert.fail('The target was not reachable with Tab');
}

module.exports={recoveryZoomContext,tabTo};
