const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
process.env.PLAYWRIGHT_BROWSERS_PATH = path.join(root, '.review-tools/browsers');
const {chromium} = require('../.review-tools/node_modules/playwright');
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        const page = await browser.newPage();
        for (const width of [1920,1024,390]) {
            await page.setViewportSize({width,height:1080});
            await page.goto('http://localhost:8080/');
            await page.evaluate(()=>document.fonts.ready);
            const footer = page.locator('.custom-published-footer');
            if (!(await footer.count())) continue;
            assert.equal(await footer.evaluate(el=>el.classList.contains('is-sticky')),false);
            const bounds = await footer.evaluate(el=>{
                const box=el.getBoundingClientRect();
                const children=[...el.children].filter(child=>getComputedStyle(child).display!=='none').map(child=>child.getBoundingClientRect());
                return {height:box.height, leading:Math.min(...children.map(child=>child.top))-box.top, trailing:box.bottom-Math.max(...children.map(child=>child.bottom))};
            });
            assert(Math.abs(bounds.leading)<2, 'Leading footer gap at '+width);
            assert(Math.abs(bounds.trailing)<2, 'Trailing footer gap at '+width);
            await footer.screenshot({path:path.join(root,`.review-tools/footer-${width}.png`)});
            console.log(`Footer ${width}px: ${bounds.height.toFixed(1)}px tall, no empty leading/trailing canvas`);
        }
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
