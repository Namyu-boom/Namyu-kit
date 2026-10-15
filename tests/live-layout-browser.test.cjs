const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'..');process.env.PLAYWRIGHT_BROWSERS_PATH=path.join(root,'.review-tools/browsers');
const {chromium}=require('../.review-tools/node_modules/playwright');
const docs=JSON.parse(fs.readFileSync(path.join(root,'.review-tools/live-docs.json'),'utf8'));
const fixture=JSON.parse(fs.readFileSync(path.join(root,'.review-tools/cms-preview.json'),'utf8')).editor;
function measure(selector) {
    const canvas=document.querySelector(selector),bounds=canvas.getBoundingClientRect();
    return [...canvas.querySelectorAll(':scope > .canvas-block,:scope > .published-block,:scope > .custom-header-block')].map(el=>{
        const rect=el.getBoundingClientRect(),style=getComputedStyle(el),span=el.querySelector(':scope > .block-content');
        const lines=[];
        if(span?.firstChild?.nodeType===Node.TEXT_NODE){
            for(let index=0;index<span.firstChild.length;index++){
                const range=document.createRange();range.setStart(span.firstChild,index);range.setEnd(span.firstChild,index+1);
                const r=range.getBoundingClientRect();if(r.width>0&&r.height>0&&!lines.some(line=>Math.abs(line-r.y/bounds.width)<0.0001))lines.push(r.y/bounds.width);
            }
        }
        return {id:el.dataset.id||el.id.replace(/^(block-|header-block-)/,''),x:(rect.x-bounds.x)/bounds.width,y:(rect.y-bounds.y)/bounds.height,width:rect.width/bounds.width,height:rect.height/bounds.height,font:parseFloat(style.fontSize),line:parseFloat(style.lineHeight),lines:lines.length,text:span?.textContent||''};
    });
}
(async()=>{
 const browser=await chromium.launch({headless:true});try{
    const page=await browser.newPage({bypassCSP:true,viewport:{width:1710,height:1000}});
    await page.goto('http://localhost:8080/home/',{waitUntil:'domcontentloaded'});await page.evaluate(()=>document.fonts.ready);
    const publicBlocks=await page.evaluate(measure,'.published-page');
    const publicCanvasWidth=await page.locator('.published-page').evaluate(el=>el.getBoundingClientRect().width);
    const publicCommon=await page.evaluate(measure,'.custom-published-header');
    const fonts=await page.locator('link[href*="/assets/css/core/fonts.css"]').first().getAttribute('href');
    const links=[...fixture.matchAll(/<link\b[^>]*href="([^\"]+)"[^>]*>/g)].map(match=>match[1]).filter(href=>href.startsWith('/assets/')&&href.includes('.css'));
    await page.setContent(fixture.replace(/<link\b[^>]*>/g,'').replace(/<script\b[\s\S]*?<\/script>/g,''));
    for(const href of links)await page.addStyleTag({content:fs.readFileSync(path.join(root,'public',href.split('?')[0]),'utf8')});
    if(fonts)await page.addStyleTag({url:fonts});
    await page.evaluate(doc=>{const editor=document.querySelector('#page-editor');editor.dataset.document=JSON.stringify(doc.home);editor.dataset.commonDocument=JSON.stringify(doc.common);editor.dataset.pageKey='home';window.fetch=async()=>({ok:true,json:async()=>({ok:true})});},docs);
    for (const file of ['editor-model.js','editor-tools.js']) await page.addScriptTag({content:fs.readFileSync(path.join(root,'public/assets/js/editor',file),'utf8')});
        await page.addScriptTag({content:fs.readFileSync(path.join(root,'public/assets/js/editor/page-editor.js'),'utf8')});await page.evaluate(()=>document.fonts.ready);
    const editorBlocks=await page.evaluate(measure,'.editor-canvas');
    for(const actual of publicBlocks){
        const expected=editorBlocks.find(block=>block.id===actual.id);assert(expected,'Public block not found in editor: '+actual.id);
        for(const key of ['x','y','width','height'])assert(Math.abs(actual[key]-expected[key])<0.0001,`${actual.id} ${key}: editor ${expected[key]}, public ${actual[key]}`);
        assert(Math.abs(actual.font*docs.home.canvas.width/publicCanvasWidth-expected.font)<0.05,'Font scale mismatch '+actual.id);
        assert(Math.abs(actual.line*docs.home.canvas.width/publicCanvasWidth-expected.line)<0.05,'Line spacing mismatch '+actual.id);
        assert.equal(actual.text,expected.text,'Public template changed text whitespace '+actual.id);
        assert.equal(actual.lines,expected.lines,'Automatic wrapping mismatch '+actual.id);
    }
    await page.getByRole('button',{name:'공통 요소 미리보기',exact:true}).click();
    const editorCommon=await page.evaluate(measure,'.common-preview-layer');
    for(const actual of publicCommon){const expected=editorCommon.find(block=>block.id===actual.id);assert(expected,'Common block missing in editor '+actual.id);for(const key of ['x','y','width','height'])assert(Math.abs(actual[key]-expected[key])<0.0001,'Common layer geometry mismatch '+actual.id+' '+key);assert.equal(actual.text,expected.text,'Common text whitespace mismatch '+actual.id);}
    await page.screenshot({path:path.join(root,'.review-tools/live-editor.png'),fullPage:true});
    console.log('Live home/editor comparison passed: '+publicBlocks.length+' page blocks and '+publicCommon.length+' common blocks, relative coordinates, dimensions, font size, line spacing, exact text, automatic wrapping');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1});
