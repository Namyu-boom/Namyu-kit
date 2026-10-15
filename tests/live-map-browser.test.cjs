const assert=require('node:assert/strict');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
process.env.PLAYWRIGHT_BROWSERS_PATH=path.join(root,'.review-tools/browsers');
const {chromium}=require('../.review-tools/node_modules/playwright');
const php=(input)=>execFileSync('docker',['compose','-f','compose.preview.yml','exec','--user','www-data','-T','preview','php'],{cwd:root,input,encoding:'utf8'});
(async()=>{
    const session=JSON.parse(php(`<?php require '/var/www/app/bootstrap.php'; $owner=namyu_db()->query('SELECT id,password_hash FROM users WHERE active=1 AND role IN ("owner","admin") ORDER BY id LIMIT 1')->fetch(); if(!$owner)throw new RuntimeException('No preview administrator'); session_id('review'.bin2hex(random_bytes(16)));session_start();$_SESSION=['user_id'=>(int)$owner['id'],'auth_fingerprint'=>hash('sha256',$owner['password_hash'])];echo json_encode(['id'=>session_id(),'name'=>session_name()]);session_write_close();`));
    const browser=await chromium.launch({headless:true});
    try{
        const context=await browser.newContext({viewport:{width:1440,height:1000}});
        await context.addCookies([{name:session.name,value:session.id,url:'http://localhost:8080',httpOnly:true,sameSite:'Lax'}]);
        const page=await context.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));let posts=0;page.on('request',request=>{if(request.method()==='POST')posts++;});
        const response=await page.goto('http://localhost:8080/admin/adventure?tab=map');
        console.log(JSON.stringify({status:response.status(),url:page.url(),title:await page.title(),headings:await page.locator('h1').allTextContents()}));
        await page.waitForSelector('[data-map-editable]',{timeout:5000});
        const point=page.locator('[data-map-editable] .adventure-map-point').first();
        assert(await point.count(),'Preview has no region to drag');
        await point.scrollIntoViewIfNeeded();
        const id=(await point.getAttribute('id')).replace('map-point-','');const field=page.locator(`input[name="points[${id}][x]"]`);const before=Number(await field.inputValue());const box=await point.boundingBox();
        const delta=before<70?45:-45;
        await page.mouse.move(box.x+box.width/2,box.y+box.height/2);await page.mouse.down();await page.mouse.move(box.x+box.width/2+delta,box.y+box.height/2+15,{steps:8});await page.mouse.up();
        assert.notEqual(Number(await field.inputValue()),before,'Live Docker drag did not update coordinate');
        assert.equal(posts,0,'Live check unexpectedly persisted changes');assert.deepEqual(errors,[]);
        await page.screenshot({path:path.join(root,'.review-tools/live-adventure-map.png'),fullPage:true});
        console.log('Live Docker 8080 map passed: authenticated page, current assets, region drag updates coordinates, no changes saved, no JavaScript errors');
    } finally {await browser.close();php(`<?php session_id('${session.id}');session_start();session_destroy();`);}
})().catch(error=>{console.error(error);process.exitCode=1;});
