const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const { JSDOM } = require("../.review-tools/node_modules/jsdom");

const editorSource = fs.readFileSync(
    path.join(__dirname, "../public/assets/js/editor/page-editor.js"),
    "utf8",
);
const viewSource = fs.readFileSync(path.join(__dirname, "../app/views/page/page-editor.php"), "utf8");
const settle = () => new Promise((resolve) => setImmediate(resolve));
function setup(extraPage = null) {
    const dom = new JSDOM(viewSource.replace(/<\?(?:php|=)[\s\S]*?\?>/g, ""), {
        url: "http://localhost:8080/admin/pages/?page=common-header",
    });
    const document = dom.window.document;
    const root = document.querySelector("#page-editor");
    root.dataset.pageKey = extraPage?.key || "common-header";
    root.dataset.document = JSON.stringify({
        canvas: { width: 1920, height: 1080 },
        blocks: [{ id: "brand", type: "text", content: "NAMYU" }],
    });
    root.dataset.commonDocument = "{}";
    const pages = {
        "common-header": { label: "Common", path: "/home" },
        home: { label: "Home", path: "/home" },
        "custom-a": { label: "Custom", path: "/p/a" },
    };
    if (extraPage) pages[extraPage.key] = extraPage.meta;
    root.dataset.pages = JSON.stringify(pages);
    root.dataset.csrf = "token";
    const picker = root.querySelector(".page-picker");
    picker.replaceChildren(
        ...Object.keys(pages).map((value) => {
            const option = document.createElement("option");
            option.value = value;
            option.textContent = value;
            return option;
        }),
    );
    picker.value = root.dataset.pageKey;
    const navigations = [],
        requests = [];
    let fetchImplementation = async () => ({ ok: true, json: async () => ({ ok: true }) });
    const context = {
        document,
        Event: dom.window.Event,
        window: {
            location: { assign: (url) => navigations.push(url) },
            addEventListener: () => {},
            removeEventListener: () => {},
        },
        setTimeout: () => 1,
        clearTimeout: () => {},
        requestAnimationFrame: (callback) => callback(),
        URLSearchParams,
        HTMLInputElement: dom.window.HTMLInputElement,
        HTMLTextAreaElement: dom.window.HTMLTextAreaElement,
        HTMLSelectElement: dom.window.HTMLSelectElement,
        fetch: async (url, options) => {
            requests.push({ url, options });
            return fetchImplementation(url, options);
        },
    };
    for (const name of ["editor-model.js", "editor-tools.js"])
        vm.runInNewContext(
            fs.readFileSync(path.join(__dirname, "../public/assets/js/editor", name), "utf8"),
            context,
        );
    vm.runInNewContext(editorSource, context);
    return {
        dom,
        document,
        picker,
        navigations,
        requests,
        setFetch: (fn) => {
            fetchImplementation = fn;
        },
        change: () => picker.dispatchEvent(new dom.window.Event("change")),
    };
}
(async () => {
    assert.doesNotMatch(viewSource, /\bonchange=/, "Picker must work without inline JavaScript under CSP");
    {
        const env = setup({
            key: "menu-template-example",
            meta: { label: "Template", kind: "menu-template", path: "#menu-template" },
        });
        assert.equal(
            env.document.querySelector(".header-settings-link").getAttribute("href"),
            "/preview/draft/menu-template-example",
        );
        env.dom.window.close();
    }
    {
        const env = setup(),
            search = env.document.querySelector(".page-picker-search input");
        search.value = "custom";
        search.dispatchEvent(new env.dom.window.Event("input", { bubbles: true }));
        assert.equal(env.picker.querySelector("[value=home]").hidden, true);
        assert.equal(env.picker.querySelector("[value=custom-a]").hidden, false);
        assert.equal(env.picker.querySelector("[value=common-header]").disabled, false);
        search.value = "";
        search.dispatchEvent(new env.dom.window.Event("input", { bubbles: true }));
        assert.equal(env.picker.querySelector("[value=home]").hidden, false);
        env.dom.window.close();
    }
    {
        const env = setup();
        env.picker.value = "home";
        env.change();
        await settle();
        assert.deepEqual(env.navigations, ["/admin/pages/?page=home"]);
        assert.equal(env.requests.length, 0);
        env.dom.window.close();
    }
    {
        const env = setup();
        env.document.querySelector("[data-add=text]").click();
        env.picker.value = "custom-a";
        env.change();
        await settle();
        assert.equal(env.requests.length, 1);
        assert.equal(env.requests[0].options.body.get("page_key"), "common-header");
        assert.equal(JSON.parse(env.requests[0].options.body.get("document")).blocks.length, 2);
        assert.deepEqual(env.navigations, ["/admin/pages/?page=custom-a"]);
        env.dom.window.close();
    }
    {
        const env = setup();
        env.setFetch(async () => ({ ok: false, json: async () => ({ ok: false, message: "Save failed" }) }));
        env.document.querySelector("[data-add=text]").click();
        env.picker.value = "home";
        env.change();
        await settle();
        assert.equal(env.navigations.length, 0);
        assert.equal(env.picker.value, "common-header");
        assert.equal(env.picker.disabled, false);
        assert.equal(env.document.querySelector("#save-state").textContent, "Save failed");
        env.dom.window.close();
    }
    {
        const env = setup();
        let resolveSave;
        env.setFetch(
            () =>
                new Promise((resolve) => {
                    resolveSave = resolve;
                }),
        );
        env.document.querySelector("[data-add=text]").click();
        env.document.querySelector("[data-action=publish]").click();
        env.picker.value = "home";
        env.change();
        await settle();
        assert.equal(env.navigations.length, 0);
        assert.equal(env.requests.length, 1);
        resolveSave({ ok: true, json: async () => ({ ok: true }) });
        await settle();
        assert.deepEqual(env.navigations, ["/admin/pages/?page=home"]);
        assert.equal(env.requests.length, 1);
        env.dom.window.close();
    }
    console.log(
        "Editor regression tests passed: CSP-safe selection, immediate navigation, save before switch, save failure, in-flight save",
    );
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
