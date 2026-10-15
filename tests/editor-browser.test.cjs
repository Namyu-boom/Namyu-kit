const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
process.env.PLAYWRIGHT_BROWSERS_PATH = path.resolve(__dirname, '../.review-tools/browsers');
const { chromium } = require('../.review-tools/node_modules/playwright');
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        const page = await browser.newPage({viewport:{width:1440,height:1000}});
        const root = path.resolve(__dirname, '..');
        let html = fs.readFileSync(path.join(root,'app/views/page/page-editor.php'),'utf8').replace(/<\?(?:php|=)[\s\S]*?\?>/g,'');
        html = html.replace(/<link\b[^>]*>/g,'').replace(/<script\b[\s\S]*?<\/script>/g,'');
        await page.setContent(html);
        for (const file of ['base.css','admin.css','page-editor.css','page-editor-pan.css','page-editor-navigation.css']) {
            const filename = path.join(root,'public/assets/css',file === 'base.css' ? 'core/' + file : file === 'admin.css' ? 'admin/' + file : 'editor/' + file);
            if (fs.existsSync(filename)) await page.addStyleTag({content:fs.readFileSync(filename,'utf8')});
        }
        await page.evaluate(() => {
            const editor=document.querySelector('#page-editor');
            editor.dataset.pageKey='common-header';
            editor.dataset.document=JSON.stringify({canvas:{width:1920,height:1080},blocks:[{id:'image',type:'image',source:'',content:'Image',x:1800,y:50,width:100,height:50,naturalWidth:200,naturalHeight:100}]});
            editor.dataset.commonDocument='{}';editor.dataset.pages='{}';editor.dataset.csrf='review';
        });
        for (const file of ['editor-model.js','editor-tools.js']) await page.addScriptTag({content:fs.readFileSync(path.join(root,'public/assets/js/editor',file),'utf8')});
        await page.addScriptTag({content:fs.readFileSync(path.join(root,'public/assets/js/editor/page-editor.js'),'utf8')});
        const buttons=page.locator('[data-zoom="in"]');
        if (await buttons.count() === 0) throw new Error('Zoom controls not found');
        await buttons.last().click();await buttons.last().click();await buttons.last().click();
        const geometry = await page.evaluate(() => {
            const frame=document.querySelector('.canvas-frame'),canvas=document.querySelector('.editor-canvas');
            frame.scrollLeft=frame.scrollWidth;
            return {scrollWidth:frame.scrollWidth,width:frame.clientWidth,scrollLeft:frame.scrollLeft,right:canvas.getBoundingClientRect().right,frameRight:frame.getBoundingClientRect().right};
        });
        assert(geometry.scrollWidth>geometry.width,'Zoomed canvas has no horizontal overflow');
        assert(geometry.scrollLeft>0,'Horizontal scrolling failed');
        assert(geometry.right<=geometry.frameRight+2,'Right side of canvas cannot be reached');
        await page.setContent('<div class="custom-published-header" style="--custom-header-width:1920px;--custom-header-height:1080">Common</div><main style="height:3000px">Content</main>');
        await page.addStyleTag({content:fs.readFileSync(path.join(root,'public/assets/css/core/published-page.css'),'utf8')});
        const before=await page.locator('.custom-published-header').boundingBox();
        await page.evaluate(()=>window.scrollTo(0,300));
        const after=await page.locator('.custom-published-header').boundingBox();
        assert(Math.abs(before.y-after.y-300)<2,'Common elements remain fixed while scrolling');
        console.log('Chromium tests passed: zoomed canvas horizontal reach and common elements scrolling');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
