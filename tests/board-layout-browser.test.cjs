const assert=require('node:assert/strict');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
process.env.PLAYWRIGHT_BROWSERS_PATH=path.join(root,'.review-tools/browsers');
const {chromium}=require('../.review-tools/node_modules/playwright');
(async()=>{
    const browser=await chromium.launch({headless:true});
    try {
        const page=await browser.newPage({viewport:{width:1600,height:1000}});
        const response=await page.goto('http://localhost:8080/board/notice');
        assert.equal(response.status(),200);
        const region=page.locator('.published-block:has(>.template-feature)');
        assert.equal(await region.count(),1);
        assert(await region.locator('form').count()>0,'Real board controls missing');
        assert.equal(await page.locator('main').count(),1,'Nested main from embedded native board');
        const dimensions=await region.evaluate(el=>({width:el.clientWidth,height:el.clientHeight,overflow:getComputedStyle(el).overflow,scroll:el.scrollHeight}));
        assert.equal(dimensions.overflow,'auto');
        assert(dimensions.height>100 && dimensions.width>300);
        await page.screenshot({path:path.join(root,'.review-tools/board-layout-desktop.png'),fullPage:true});
        await page.setViewportSize({width:390,height:844});
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2),false,'Board template overflows mobile page');
        assert(await region.locator('.template-feature').evaluate(el=>parseFloat(getComputedStyle(el).fontSize))>=14,'Board controls too small');
        console.log('Board layout passed: native content inside one movable scroll region, no nested document, mobile controls remain readable');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
