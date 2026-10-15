const assert = require("node:assert/strict"),
    fs = require("node:fs"),
    path = require("node:path");
const root = path.resolve(__dirname, "..");
process.env.PLAYWRIGHT_BROWSERS_PATH = path.join(root, ".review-tools/browsers");
const { chromium } = require("../.review-tools/node_modules/playwright");
(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } }),
            errors = [];
        page.on("pageerror", (error) => errors.push(error.message));
        let html = fs
            .readFileSync(path.join(root, "app/views/page/page-editor.php"), "utf8")
            .replace(/<\?(?:php|=)[\s\S]*?\?>/g, "")
            .replace(/<link\b[^>]*>/g, "")
            .replace(/<script\b[\s\S]*?<\/script>/g, "");
        await page.setContent(html);
        for (const file of [
            "core/base.css",
            "core/published-page.css",
            "editor/page-editor.css",
            "editor/page-editor-extra.css",
            "editor/page-editor-layout-fix.css",
            "editor/page-editor-pan.css",
            "editor/page-editor-navigation.css",
        ])
            await page.addStyleTag({
                content: fs.readFileSync(path.join(root, "public/assets/css", file), "utf8"),
            });
        await page.evaluate(() => {
            const root = document.querySelector("#page-editor");
            root.dataset.pageKey = "guide";
            root.dataset.pages = JSON.stringify({ guide: { label: "Guide", path: "/guide" } });
            root.dataset.commonDocument = "{}";
            root.dataset.revision = "initial";
            root.dataset.csrf = "token";
            root.dataset.document = JSON.stringify({
                canvas: { width: 1920, height: 1080 },
                blocks: [
                    { id: "a", type: "text", content: "First", x: 100, y: 100, width: 200, height: 100 },
                    { id: "b", type: "text", content: "Second", x: 500, y: 300, width: 200, height: 100 },
                    { id: "c", type: "text", content: "Third", x: 900, y: 500, width: 200, height: 100 },
                ],
            });
            window.saved = [];
            window.fetch = async (url, options) => {
                window.saved.push(Object.fromEntries(options.body));
                return {
                    ok: true,
                    json: async () => ({ ok: true, revision: "saved-" + window.saved.length }),
                };
            };
        });
        for (const file of ["editor-model.js", "editor-tools.js", "page-editor.js"])
            await page.addScriptTag({
                content: fs.readFileSync(path.join(root, "public/assets/js/editor", file), "utf8"),
            });
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        await page.locator("[data-id=a]").click();
        const inline = page.locator('[data-id=a] [contenteditable]');
        assert.equal(await inline.count(), 1);
        await inline.fill('한글 직접 입력\n<script>text only</script>');
        assert.equal(await page.locator('#prop-content').inputValue(), '한글 직접 입력\n<script>text only</script>');
        assert.equal(await inline.locator('script').count(), 0);
        await inline.press('Escape');
        assert.equal(await page.locator('[data-id=a] [contenteditable]').count(), 0);
        assert.equal(await page.locator('.property-tabs').getAttribute('aria-orientation'), 'vertical');
        await page.locator('[data-property-tab=content]').focus();
        await page.keyboard.press('ArrowDown');
        assert.equal(await page.locator('[data-property-tab=design]').getAttribute('aria-selected'), 'true');
        await page.locator('[data-property-tab=content]').click();
        await page.locator("#prop-visibility").selectOption("member");
        await page.locator("[data-property-tab=design]").click();
        await page.locator("#prop-text-align").selectOption("right");
        assert.equal(
            await page.locator("[data-id=a]").evaluate((el) => getComputedStyle(el).textAlign),
            "right",
        );
        await page.locator("[data-token-name]").fill("Accent");
        await page.locator("[data-token-save]").click();
        const token = await page.locator("[data-token]").inputValue();
        assert(token);
        await page.locator("[data-id=b]").click({ modifiers: ["Shift"] });
        assert.equal(await page.locator(".canvas-block.selected").count(), 2, "Shift selection failed");
        await page.locator("[data-align=left]").click();
        assert.equal(
            await page.locator("[data-id=a]").evaluate((el) => el.style.left),
            await page.locator("[data-id=b]").evaluate((el) => el.style.left),
        );
        await page.locator("[data-group]").click();
        const canvasBox = await page.locator("#editor-canvas").boundingBox();
        await page
            .locator("#editor-canvas")
            .click({ position: { x: canvasBox.width - 20, y: canvasBox.height - 20 } });
        await page.locator("[data-id=a]").click();
        assert.equal(await page.locator(".canvas-block.selected").count(), 2, "Group selection failed");
        const before = await page.locator("[data-id=a]").boundingBox(),
            otherBefore = await page.locator("[data-id=b]").boundingBox();
        await page.mouse.move(before.x + 20, before.y + 20);
        await page.mouse.down();
        await page.mouse.move(before.x + 80, before.y + 50, { steps: 8 });
        await page.mouse.up();
        const after = await page.locator("[data-id=a]").boundingBox(),
            otherAfter = await page.locator("[data-id=b]").boundingBox();
        assert(Math.abs(after.x - before.x - (otherAfter.x - otherBefore.x)) < 1, "Group drag drift");
        assert(Math.abs(after.y - before.y - (otherAfter.y - otherBefore.y)) < 1, "Group drag y drift");
        const snapped = await page.evaluate(() =>
            window.NamyuEditorTools.snap(
                { x: 97, y: 146, width: 20, height: 20 },
                [{ x: 100, y: 150, width: 50, height: 50 }],
                { width: 1000, height: 1000 },
                8,
            ),
        );
        assert.equal(snapped.x, 100);
        assert.equal(snapped.y, 150);
        assert.equal(snapped.guides.length, 2);
        await page.locator("[data-action=publish]").click();
        let saved = await page.evaluate(() => window.saved.at(-1));
        let document = JSON.parse(saved.document);
        assert.equal(document.blocks[0].visibility, "member");
        assert.equal(document.blocks[0].style.textAlign, "right");
        assert(document.tokens[token]);
        assert.equal(document.blocks[0].groupId, document.blocks[1].groupId);
        assert.equal(saved.publish, "1");
        assert.equal(saved.revision, "initial");
        await page.locator('[data-fit-height]').click();
        assert(Number(await page.locator('#canvas-height').inputValue()) < 1080);
        await page.locator('[data-id=a]').click();
        await page.locator('[data-property-tab=design]').click();
        await page.locator('[data-font-preview]').selectOption('jua');
        assert((await page.locator('[data-font-preview]').evaluate(el => getComputedStyle(el).fontFamily)).includes('Jua'));
        assert((await page.locator('[data-font-preview] option[value="gowun-batang"]').evaluate(el => getComputedStyle(el).fontFamily)).includes('Gowun Batang'));
        await page.locator("#layout-mode").selectOption("grid");
        const fittedGrid = await page.evaluate(() => ({
            height: document.querySelector('.editor-canvas').offsetHeight,
            stage: document.querySelector('.canvas-stage').offsetHeight,
            zoom: Number(document.querySelector('.canvas-frame').style.getPropertyValue('--canvas-zoom')),
        }));
        assert(Math.abs(fittedGrid.stage - (fittedGrid.height * fittedGrid.zoom + 96)) < 2);
        assert(fittedGrid.height < 1080);
        await page.locator("[data-grid-columns]").fill("2");
        await page.locator("[data-grid-columns]").dispatchEvent("change");
        assert.equal(
            await page.locator("#editor-canvas").evaluate((el) => getComputedStyle(el).display),
            "grid",
        );
        const gridA = await page.locator("[data-id=a]").boundingBox(),
            gridB = await page.locator("[data-id=b]").boundingBox();
        assert(Math.abs(gridA.y - gridB.y) < 1);
        assert(gridB.x > gridA.x);
        await page.locator("[data-view=mobile]").click();
        await page.locator("[data-grid-columns]").fill("1");
        await page.locator("[data-grid-columns]").dispatchEvent("change");
        await page.locator("[data-id=c]").click();
        await page.locator('[data-property-tab=design]').click();
        await page.locator('#prop-font-size').fill('18');
        await page.locator('#prop-font-size').dispatchEvent('input');
        await page.locator('#prop-line-height').fill('27');
        await page.locator('#prop-line-height').dispatchEvent('input');
        await page.locator("[data-property-tab=layout]").click();
        await page.locator("#prop-hidden").check();
        await page.locator("[data-action=publish]").click();
        saved = await page.evaluate(() => window.saved.at(-1));
        document = JSON.parse(saved.document);
        assert.equal(saved.publish, "1");
        assert(saved.revision.startsWith("saved-"));
        assert.equal(document.grid.mobileColumns, 1);
        assert.equal(document.mobile.blocks.c.hidden, true);
        assert.equal(document.mobile.blocks.c.fontSize,18);
        assert.equal(document.mobile.blocks.c.lineHeight,27);
        assert.equal(document.blocks.find(block=>block.id==='c').style.fontSize,32);
        assert.equal(errors.length, 0, errors.join("\n"));
        await page.screenshot({ path: path.join(root, ".review-tools/session-editor.png"), fullPage: true });
        const panelWidths = await page.locator('.editor-properties').evaluate(el => ({client:el.clientWidth, scroll:el.scrollWidth}));
        assert(panelWidths.scroll <= panelWidths.client + 1, 'Property panel overflows horizontally');
        const tabBox = await page.locator('.property-tabs').boundingBox();
        const fieldBox = await page.locator('#property-panel-layout').boundingBox();
        assert(tabBox.x + tabBox.width <= fieldBox.x, 'Vertical tabs overlap property fields');
        await page.locator('.editor-properties').screenshot({path:path.join(root,'.review-tools/properties-selected.png')});
        await page.locator('.editor-canvas').dispatchEvent('click');
        const emptyBox = await page.locator('#empty-properties').boundingBox();
        const layerBox = await page.locator('.layer-panel').boundingBox();
        assert(Math.abs(emptyBox.x - layerBox.x) < 1, 'Empty state and layers must use the same full width');
        assert(emptyBox.width > 280, 'Empty state is squeezed into a narrow column');
        await page.locator('.editor-properties').screenshot({path:path.join(root,'.review-tools/properties-empty.png')});
        for(const width of [390,768,1024]) {
            await page.setViewportSize({width,height:1000});
            const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+2);
            assert.equal(overflow,false,'Editor page overflows at '+width+'px');
            if(width===390){await page.locator('[data-property-toggle]').click();assert.equal(await page.locator('.editor-properties').isVisible(),true,'Mobile property panel unreachable');}
        }
        await page.setViewportSize({width:1600,height:1000});
        await page.locator('[data-view=desktop]').click();
        await page.locator('[data-add=shape]').click();
        assert.equal(await page.locator('.canvas-block.selected .block-content').innerText(), '', 'Empty shape must have no label');
        await page.locator('[data-property-tab=content]').click();
        await page.locator('#prop-content').fill('직접 넣은 도형 글자');
        await page.locator('#prop-content').dispatchEvent('input');
        assert.equal(await page.locator('.canvas-block.selected .block-content').innerText(), '직접 넣은 도형 글자');
        await page.locator('[data-add=code]').click();
        await page.locator('[data-property-tab=content]').click();
        for(const [key,value] of Object.entries({html:'<b>내 코드</b>',css:'b{color:red}',js:'document.body.dataset.ok="yes"'})) await page.locator(`[data-code-field=${key}]`).fill(value);
        const codeFrame = page.locator('.canvas-block.selected iframe');
        assert.equal(await codeFrame.getAttribute('sandbox'),'allow-scripts');
        assert.equal(JSON.parse(decodeURIComponent((await codeFrame.getAttribute('src')).split('#')[1])).execute,false);
        await page.locator('[data-code-run=true]').click();
        assert.equal(JSON.parse(decodeURIComponent((await codeFrame.getAttribute('src')).split('#')[1])).execute,true);
        await page.locator('[data-code-run=false]').click();
        assert.equal(JSON.parse(decodeURIComponent((await codeFrame.getAttribute('src')).split('#')[1])).execute,false);
        await page.locator('[data-action=publish]').click();
        const finalDoc=JSON.parse(await page.evaluate(()=>window.saved.at(-1).document));
        const savedCode=finalDoc.blocks.find(block=>block.type==='code');
        assert.equal(savedCode.code.html,'<b>내 코드</b>');
        assert.equal(savedCode.code.js,'document.body.dataset.ok="yes"');
        await page.locator('#layout-mode').selectOption('free');
        await page.locator('[data-add=board-region]').click();
        const boardRegion=page.locator('.canvas-block.is-board-region');
        assert.equal(await boardRegion.count(),1);
        assert.equal(await boardRegion.locator('[contenteditable]').count(),0,'Functional board region must not edit placeholder text');
        const regionBefore=await boardRegion.boundingBox();
        await boardRegion.scrollIntoViewIfNeeded();
        const dragBox=await boardRegion.boundingBox();
        await page.mouse.move(dragBox.x+30,dragBox.y+30);
        await page.mouse.down();
        await page.mouse.move(dragBox.x+75,dragBox.y+65,{steps:5});
        await page.mouse.up();
        const regionAfter=await boardRegion.boundingBox();
        assert(regionAfter.x>dragBox.x+10 && regionAfter.y>dragBox.y+10,'Board region is not draggable: '+JSON.stringify({dragBox,regionAfter}));
        await page.locator('[data-property-tab=layout]').click();
        for(const [key,value] of Object.entries({x:200,y:240,width:860,height:420})) {
            await page.locator('#prop-'+key).fill(String(value));
            await page.locator('#prop-'+key).dispatchEvent('input');
        }
        await page.locator('[data-add=board-region]').click();
        assert.equal(await boardRegion.count(),1,'Duplicate functional board region added');
        await page.locator('[data-action=publish]').click();
        let boardDoc=JSON.parse(await page.evaluate(()=>window.saved.at(-1).document));
        let savedRegion=boardDoc.blocks.find(block=>block.type==='board-region');
        assert.equal(savedRegion.x,200);assert.equal(savedRegion.width,860);
        const regionId=savedRegion.id;
        await page.locator('[data-view=mobile]').click();
        await boardRegion.click();
        await page.locator('[data-property-tab=layout]').click();
        for(const [key,value] of Object.entries({x:12,y:80,width:360,height:500})) {
            await page.locator('#prop-'+key).fill(String(value));
            await page.locator('#prop-'+key).dispatchEvent('input');
        }
        await page.locator('[data-action=publish]').click();
        boardDoc=JSON.parse(await page.evaluate(()=>window.saved.at(-1).document));
        assert.equal(boardDoc.blocks.find(block=>block.id===regionId).x,200,'Mobile move changed desktop position');
        assert.equal(boardDoc.mobile.blocks[regionId].x,12);
        assert.equal(boardDoc.mobile.blocks[regionId].height,500);
        assert.equal(await page.locator('[data-action=save]').count(),0,'Draft button remains');
        const validWidth=await page.locator('#prop-width').inputValue();
        await page.locator('#prop-width').fill('999999999');await page.locator('#prop-width').dispatchEvent('change');
        assert.equal(await page.locator('#prop-width').inputValue(),validWidth,'Invalid size did not restore previous value');
        await page.locator('#prop-width').fill('');await page.locator('#prop-width').dispatchEvent('change');
        assert.equal(await page.locator('#prop-width').inputValue(),validWidth,'Empty size did not restore previous value');
        await page.locator('[data-action=publish]').click();
        const boundedDoc=JSON.parse(await page.evaluate(()=>window.saved.at(-1).document));assert.equal(boundedDoc.mobile.blocks[regionId].width,360,'Invalid value changed saved geometry');
        console.log(
            "Session Chromium tests passed: property tabs, visibility, text alignment, tokens, multi-selection, grouping, dragging, snapping, grids, mobile hiding, draft/publish payloads",
        );
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
