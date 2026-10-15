const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const root = path.resolve(__dirname, "..");
process.env.PLAYWRIGHT_BROWSERS_PATH = path.join(root, ".review-tools/browsers");
const { chromium } = require("../.review-tools/node_modules/playwright");
const fixtures = JSON.parse(fs.readFileSync(path.join(root, ".review-tools/cms-preview.json"), "utf8"));
(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } });
        const errors = [];
        page.on("pageerror", (error) => errors.push(error.message));
        async function render(key) {
            await page.setViewportSize({width:1600,height:1000});
            await page.goto("about:blank");
            const styles = [...fixtures[key].matchAll(/<link\b[^>]*href="([^\"]+)"[^>]*>/g)]
                .map((match) => match[1])
                .filter((href) => href.startsWith("/assets/") && href.includes(".css"));
            const html = fixtures[key]
                .replace(/<link\b[^>]*>/g, "")
                .replace(/<script\b[\s\S]*?<\/script>/g, "");
            await page.setContent(html);
            for (const href of styles)
                await page.addStyleTag({
                    content: fs.readFileSync(path.join(root, "public", href.split("?")[0]), "utf8"),
                });
            await page.evaluate(() => {
                window.fetch = async () => ({ ok: true, json: async () => ({ ok: true }) });
            });
            if (key === "editor") {
                await page.addStyleTag({
                    content: fs.readFileSync(
                        path.join(root, "public/assets/css/core/weather-effects.css"),
                        "utf8",
                    ),
                });
                await page.addScriptTag({
                    content: fs.readFileSync(
                        path.join(root, "public/assets/js/common/space-effects.js"),
                        "utf8",
                    ),
                });
                for (const file of ["editor-model.js", "editor-tools.js"])
                    await page.addScriptTag({
                        content: fs.readFileSync(path.join(root, "public/assets/js/editor", file), "utf8"),
                    });
                await page.addScriptTag({
                    content: fs.readFileSync(
                        path.join(root, "public/assets/js/editor/page-editor.js"),
                        "utf8",
                    ),
                });
            }
            if (key === "menus")
                await page.addScriptTag({
                    content: fs.readFileSync(
                        path.join(root, "public/assets/js/admin/admin-menus.js"),
                        "utf8",
                    ),
                });
        }
        await render("common");
        assert.equal(
            await page
                .locator(".common-settings input[type=checkbox]")
                .first()
                .evaluate((el) => el.getBoundingClientRect().width),
            16,
            "Checkbox stretched across settings panel",
        );
        assert.equal(
            await page
                .locator(".common-settings button")
                .evaluate((el) => getComputedStyle(el).backgroundColor),
            "rgb(129, 109, 142)",
            "Save button style missing",
        );
        await page.screenshot({ path: path.join(root, ".review-tools/common-settings.png"), fullPage: true });
        await render("menus");
        assert.equal(
            await page.locator("#blank-menu-card").count(),
            1,
            "Blank menu creation template missing",
        );
        const before = await page.locator("[data-menu-card]").count();
        await page.locator("[data-add-menu]").click();
        assert.equal(
            await page.locator("[data-menu-card]").count(),
            before + 1,
            "Menu cannot be added from empty template",
        );
        assert.equal(
            await page
                .locator("[data-menu-card]")
                .last()
                .locator(".menu-template-details")
                .getAttribute("open"),
            "",
            "Template selection collapsed",
        );
        assert.equal(await page.locator("text=필요한 만큼 추가").count(), 0, "Removed menu guidance remains");
        await page.screenshot({ path: path.join(root, ".review-tools/menus.png"), fullPage: true });
        await render("editor");
        assert.equal(
            await page.locator(".editor-canvas.flow-mode").count(),
            0,
            "Guide remains fixed in flow layout",
        );
        assert.equal(
            await page.locator(".common-preview-layer").count(),
            0,
            "Common image covers guide by default",
        );
        const block = page.locator(".canvas-block").first();
        assert.equal(
            await block.evaluate((el) => getComputedStyle(el).lineHeight),
            "36px",
            "Editor line height differs from saved value",
        );
        await block.click();
        await page.locator("[data-property-tab=design]").click();
        await page.locator("#prop-line-height").fill("42");
        await page.locator("#prop-line-height").dispatchEvent("input");
        assert.equal(
            await block.evaluate((el) => getComputedStyle(el).lineHeight),
            "42px",
            "Line spacing input not applied",
        );
        await page.locator("#prop-letter-spacing").fill("1.5");
        await page.locator("#prop-letter-spacing").dispatchEvent("input");
        assert.equal(
            await block.evaluate((el) => getComputedStyle(el).letterSpacing),
            "1.5px",
            "Letter spacing input not applied",
        );
        await page.locator("[data-property-tab=layout]").click();
        const slider = page.locator("#prop-x").locator("..").locator("input[type=range]");
        assert.equal(await slider.getAttribute("max"), "1920", "X range not based on canvas width");
        await page.locator("#prop-x").fill("5000");
        await page.locator("#prop-x").dispatchEvent("input");
        assert.equal(await page.locator("#prop-x").inputValue(), "1920", "X exceeded canvas width");
        await page.locator("#prop-x").fill("100");
        await page.locator("#prop-x").dispatchEvent("input");
        await page.locator("[data-add=text]").click();
        assert.equal(await page.locator(".layer-thumbnail").count(), 2, "Layer previews missing");
        const first = await page.locator(".layer-row").first().getAttribute("data-layer-id");
        await page.locator(".layer-row").first().locator('button[title="뒤로"]').click();
        assert.equal(
            await page.locator(".layer-row").last().getAttribute("data-layer-id"),
            first,
            "Layer order not updated",
        );
        const preview = page.getByRole("button", { name: "공통 요소 미리보기", exact: true });
        assert.equal(
            await preview.evaluate((el) => getComputedStyle(el).borderTopStyle),
            "solid",
            "Preview button has no CSS",
        );
        await preview.click();
        assert.equal(await preview.getAttribute("aria-pressed"), "true");
        assert.equal(
            await preview.evaluate((el) => getComputedStyle(el).backgroundColor),
            "rgb(232, 223, 237)",
            "Preview selected state missing",
        );
        await preview.click();
        await page.locator("[data-canvas-effect]").selectOption("rain");
        assert.equal(await page.locator(".editor-canvas .rain-front").count(), 1, "Front rain row missing");
        assert.equal(await page.locator(".editor-canvas .rain-back").count(), 1, "Back rain row missing");
        assert.equal(await page.locator(".editor-canvas .rain-stem").count(), 60, "Rain stems missing");
        assert.equal(
            await page
                .locator(".editor-canvas .weather-rain")
                .evaluate((el) => el.classList.contains("has-splat")),
            true,
            "Rain splashes disabled by default",
        );
        await page.locator("[data-rain-back-row]").uncheck();
        assert.equal(await page.locator(".editor-canvas .rain-back").count(), 0, "Back rain switch ignored");
        await page.locator("[data-rain-splat]").uncheck();
        assert.equal(
            await page
                .locator(".editor-canvas .weather-rain")
                .evaluate((el) => el.classList.contains("has-splat")),
            false,
            "Rain splash switch ignored",
        );
        await page.locator("[data-canvas-effect]").selectOption("none");
        assert.equal(
            await page.locator(".editor-canvas .weather-overlay").count(),
            0,
            "Disabled background effect remains",
        );
        await page.locator("[data-property-tab=design]").click();
        assert.equal(
            await page.locator("#prop-color").evaluate((el) => el.getBoundingClientRect().width),
            40,
            "Color input rendered as a full-width line",
        );
        assert.equal(
            await page.locator("#prop-background-enabled").evaluate((el) => el.getBoundingClientRect().width),
            16,
            "Background checkbox stretched",
        );
        await page.locator("[data-add=image]").click();
        await page.locator("[data-property-tab=effects]").click();
        assert.equal(
            await page.locator("[data-block-hover]").isVisible(),
            true,
            "Image hover controls hidden",
        );
        await page.locator("[data-block-hover]").selectOption("scale");
        await page.getByRole("button", { name: "블록 효과 미리보기", exact: true }).click();
        const image = page.locator(".canvas-block.type-image").last();
        await image.hover();
        await page.waitForTimeout(300);
        assert.notEqual(
            await image.evaluate((el) => getComputedStyle(el).transform),
            "none",
            "Image hover preview not applied",
        );
        await page.getByRole("button", { name: "블록 효과 미리보기", exact: true }).click();
        assert.equal(
            await image.evaluate((el) => el.classList.contains("hover-none")),
            true,
            "Authoring image keeps moving with preview disabled",
        );
        await page.screenshot({ path: path.join(root, ".review-tools/editor.png"), fullPage: true });
        await render("guide");
        const metrics = await page
            .locator("#block-typography-review")
            .evaluate((el) => ({
                font: parseFloat(getComputedStyle(el).fontSize),
                line: parseFloat(getComputedStyle(el).lineHeight),
            }));
        assert(
            Math.abs(metrics.line / metrics.font - 1.5) < 0.001,
            "Public line spacing differs from editor ratio",
        );
        for (const key of Object.keys(fixtures).filter(
            (key) => !["editor", "guide", "common", "menus"].includes(key),
        )) {
            await render(key);
            assert.equal(await page.locator("body").count(), 1, "Nested administrator document " + key);
            assert.equal(
                await page.locator(".admin-layout").count(),
                1,
                "Missing standard CMS layout " + key,
            );
            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth > window.innerWidth + 2,
            );
            assert.equal(overflow, false, "Administrator page overflows horizontally " + key);
            const missing = await page
                .locator(".admin-layout button:visible,.admin-layout input[type=checkbox]:visible")
                .evaluateAll((elements) =>
                    elements
                        .filter((el) =>
                            el.type === "checkbox"
                                ? el.getBoundingClientRect().width > 22
                                : getComputedStyle(el).borderTopStyle === "none" &&
                                  getComputedStyle(el).backgroundColor === "rgba(0, 0, 0, 0)",
                        )
                        .map((el) => el.textContent.trim()),
                );
            assert.equal(missing.length, 0, "Unstyled controls " + key + ": " + missing.join(", "));
            for(const width of [390,768]){
                await page.setViewportSize({width,height:1000});
                assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+2),false,'Administrator overflow '+key+' at '+width);
            }
        }
        assert.equal(errors.length, 0, errors.join("\n"));
        console.log(
            "CMS Chromium tests passed: " +
                Object.keys(fixtures).length +
                " screens, settings CSS, menu creation, free placement, typography, coordinate bounds, layer ordering, color controls, image hover, rain settings",
        );
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
