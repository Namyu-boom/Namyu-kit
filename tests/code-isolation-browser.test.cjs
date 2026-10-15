const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
process.env.PLAYWRIGHT_BROWSERS_PATH = path.join(root, '.review-tools/browsers');
const {chromium} = require('../.review-tools/node_modules/playwright');
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => {if(message.type()==='error') errors.push(message.text());});
        const response = await page.goto('http://localhost:8080/code-frame');
        const csp = response.headers()['content-security-policy'];
        assert(csp.includes("connect-src 'none'") && csp.includes('sandbox allow-scripts'));
        assert(!response.headers()['set-cookie'], 'Code frame must not start a session');
        await page.goto('http://localhost:8080/home');
        assert.equal(await page.evaluate(()=>jQuery.fn.jquery),'4.0.0');
        assert.equal(await page.locator('script[src="/assets/vendor/jquery/jquery-4.0.0.min.js"]').count(),1);
        const topUrl = page.url();
        let popup = false;
        page.on('popup', p => {popup=true;p.close();});
        const requests = [];
        page.on('response', response => { if(response.url().includes('isolation-probe')) requests.push(response.url()); });
        await page.evaluate(() => {
            const sentinel = document.createElement('div');
            sentinel.id='isolation-sentinel';sentinel.textContent='unchanged';
            document.body.append(sentinel);
            const sibling = document.createElement('iframe');
            sibling.id='sibling-probe';sibling.setAttribute('sandbox','allow-scripts');
            sibling.src='/code-frame#'+encodeURIComponent(JSON.stringify({html:'<p id="sibling-content">sibling unchanged</p>',css:'',js:'',execute:false}));
            document.body.append(sibling);
            const iframe = document.createElement('iframe');
            iframe.id='code-probe';iframe.setAttribute('sandbox','allow-scripts');
            iframe.setAttribute('credentialless','');iframe.style.width='240px';iframe.style.height='160px';
            const code = {
                html:'<div id="inside">inside</div>',
                css:'body{background:rgb(255,0,0)}#inside{position:fixed;inset:0;z-index:2147483647} #isolation-sentinel{display:none!important}',
                js:`
                    document.body.dataset.local='executed';
                    jQuery('#inside').text('jQuery inside only');
                    document.body.dataset.jquery=jQuery.fn.jquery;
                    jQuery.ajax({url:'/isolation-probe-jquery'}).fail(()=>document.body.dataset.jqueryNetwork='blocked');
                    try { parent.document.querySelector('#isolation-sentinel').textContent='escaped'; } catch { document.body.dataset.parent='blocked'; }
                    try { parent.frames[0].document.body.dataset.tampered='yes'; } catch { document.body.dataset.sibling='blocked'; }
                    try { document.cookie='escape=1'; } catch { document.body.dataset.cookies='blocked'; }
                    try { localStorage.setItem('escape','1'); } catch { document.body.dataset.storage='blocked'; }
                    try { top.location.href='https://example.com/isolation-probe'; } catch { document.body.dataset.navigation='blocked'; }
                    document.body.dataset.popup=String(window.open('https://example.com/isolation-probe')===null);
                    fetch('/isolation-probe').then(()=>document.body.dataset.network='escaped').catch(()=>document.body.dataset.network='blocked');
                    const image=new Image();image.src='https://example.com/isolation-probe';document.body.append(image);
                `,
                execute:true,
            };
            iframe.src='/code-frame#'+encodeURIComponent(JSON.stringify(code));
            document.body.append(iframe);
        });
        const frame = page.frameLocator('#code-probe');
        try {await frame.locator('body[data-network=blocked]').waitFor({timeout:5000});}
        catch(error) {console.log(errors);console.log(await frame.locator('body').evaluate(el=>({html:el.innerHTML,data:{...el.dataset}})));throw error;}
        const state = await frame.locator('body').evaluate(el=>({...el.dataset, background:getComputedStyle(el).backgroundColor}));
        assert.equal(state.local,'executed');
        assert.equal(state.jquery,'4.0.0');
        await frame.locator('body[data-jquery-network=blocked]').waitFor();
        assert.equal(await frame.locator('#inside').innerText(),'jQuery inside only');
        for(const key of ['parent','sibling','cookies','storage','navigation','network']) assert.equal(state[key],'blocked',key);
        assert.equal(state.popup,'true');assert.equal(popup,false);
        assert.equal(state.background,'rgb(255, 0, 0)');
        assert.equal(await page.locator('#isolation-sentinel').innerText(),'unchanged');
        assert.equal(await page.locator('#isolation-sentinel').isVisible(),true);
        assert.equal(page.url(),topUrl);
        assert.equal(await page.frameLocator('#sibling-probe').locator('#sibling-content').innerText(),'sibling unchanged');
        assert.equal(await page.frameLocator('#sibling-probe').locator('body').getAttribute('data-tampered'),null);
        assert.equal(requests.length,0,'Code issued a blocked network request');
        console.log('Code isolation passed: JS runs locally; parent DOM, CSS, cookies, storage, top navigation, popup and fetch blocked');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
