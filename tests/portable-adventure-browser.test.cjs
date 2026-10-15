const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
process.env.PLAYWRIGHT_BROWSERS_PATH = path.join(root, '.review-tools/browsers');
const { chromium } = require('../.review-tools/node_modules/playwright');
const fixtures = { ...JSON.parse(fs.readFileSync(path.join(root, 'data/review-adventure-ui.json'), 'utf8')), templates: JSON.parse(fs.readFileSync(path.join(root, 'data/review-cms-preview.json'), 'utf8')).templates };
(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        for (const [key, source] of Object.entries(fixtures)) {
            let formDepth=0;
            for(const match of source.matchAll(/<\/?form\b[^>]*>/g)) {formDepth+=match[0].startsWith('</')?-1:1;assert(formDepth>=0&&formDepth<=1,`${key} contains nested/unbalanced forms`);}
            assert.equal(formDepth,0,`${key} has unclosed form`);
            for (const width of [390, 768, 1440]) {
                await page.setViewportSize({ width, height: 1000 });
                await page.setContent(source.replace(/<script\b[\s\S]*?<\/script>/g, '').replace(/<link\b[^>]*>/g, ''));
                for (const match of source.matchAll(/<link\b[^>]*href="([^\"]+\.css[^\"]*)"/g)) {
                    const file = path.join(root, 'public', match[1].split('?')[0]);
                    await page.addStyleTag({ content: fs.readFileSync(file, 'utf8') });
                }
                await page.addScriptTag({ content: fs.readFileSync(path.join(root, 'public/assets/js/common/common-layer-fit.js'), 'utf8') });
                if(key==='adventure-edit'){
                    await page.addScriptTag({content:fs.readFileSync(path.join(root,'public/assets/js/admin/adventure-editor.js'),'utf8')});
                    assert.equal(await page.locator('#edit-monsters input[name=hp]').inputValue(),'45');
                    assert.equal(await page.locator('#edit-monsters input[name=name]').inputValue(),'Mapped enemy');
                    assert.equal(await page.locator('#edit-monsters select[name="regions[]"] option:checked').count(),1);
                }
                if(key==='adventure-map'){
                    const icon=page.locator('.adventure-region-icon').first();assert.equal(await icon.evaluate(image=>Math.round(image.getBoundingClientRect().width)),64,'Region icon size not applied');
                    await page.addScriptTag({content:fs.readFileSync(path.join(root,'public/assets/js/admin/adventure-editor.js'),'utf8')});
                    const pin=page.locator('[data-map-editable] .adventure-map-point').first();
                    const id=(await pin.getAttribute('id')).replace('map-point-','');
                    const x=page.locator(`input[name="points[${id}][x]"]`);
                    const before=Number(await x.inputValue());
                    await pin.scrollIntoViewIfNeeded();const bounds=await pin.boundingBox();
                    await page.mouse.move(bounds.x+bounds.width/2,bounds.y+bounds.height/2);await page.mouse.down();await page.mouse.move(bounds.x+bounds.width/2+35,bounds.y+bounds.height/2+12,{steps:5});await page.mouse.up();
                    assert(Number(await x.inputValue())>before,'Map drag did not update coordinate');
                    await pin.focus();const moved=Number(await x.inputValue());await page.keyboard.press('ArrowLeft');assert.equal(Number(await x.inputValue()),Math.round((moved-1)*10)/10);
                    assert((await page.locator('[data-map-status]').textContent()).includes('저장'));
                }
                const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
                if (overflow) console.log(await page.evaluate(() => [...document.querySelectorAll('body *')].map((node) => ({ tag: node.tagName, cls: node.className, width: node.getBoundingClientRect().width, right: node.getBoundingClientRect().right })).filter((node) => node.right > innerWidth + 1).slice(0, 12)));
                assert.equal(overflow, false, `${key} overflows at ${width}`);
                if (key === 'templates') {
                    await page.addScriptTag({ content: fs.readFileSync(path.join(root, 'public/assets/js/admin/template-package.js'), 'utf8') });
                    await page.evaluate(() => {
                        const transfer = new DataTransfer();
                        transfer.items.add(new File(['PK'], 'portable.zip', { type: 'application/zip' }));
                        document.getElementById('template-drop-zone').dispatchEvent(new DragEvent('drop', { dataTransfer: transfer, bubbles: true, cancelable: true }));
                    });
                    assert.equal(await page.locator('input[name=package]').evaluate((input) => input.files[0].name), 'portable.zip');
                    assert.equal(await page.locator('input[name=package]').evaluate((input) => input.validity.valid), true);
                    assert.equal(await page.locator('button[value=apply-common]').count(), 2);
                }
            }
        }
        assert.deepEqual(errors, []);
        console.log(`Portable/adventure browser passed: ${Object.keys(fixtures).length} screens × 3 widths, ZIP drag/drop, common element controls, no JS errors`);
    } finally { await browser.close(); }
})().catch((error) => { console.error(error); process.exitCode = 1; });
