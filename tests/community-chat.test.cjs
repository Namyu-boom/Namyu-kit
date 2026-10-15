// Run with: node tests/community-chat.test.cjs
// Local test dependency: npm install --prefix .review-tools jsdom
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const { JSDOM } = require("../.review-tools/node_modules/jsdom");

(async () => {
    const dom = new JSDOM(
        '<p data-chat-status></p><div data-chat-messages data-room="7" data-csrf="token"></div>',
        {
            url: "https://community.example/chat?room=7",
            runScripts: "outside-only",
            pretendToBeVisual: true,
        },
    );
    const { window } = dom;
    const timers = [];
    let requests = 0;
    let responseStatus = 200;
    let messages = Array.from({ length: 200 }, (_, index) => ({
        id: index + 2,
        name: "Member",
        body: `Message ${index + 2}`,
        time: "2026-10-14 12:00:00",
    }));
    messages[199].body = '<img src=x onerror="alert(1)">';
    window.setTimeout = (callback) => timers.push(callback);
    window.fetch = async (url, options) => {
        if (options?.method === "POST") {
            assert.equal(options.body.get("action"), "read");
            assert.equal(options.body.get("csrf_token"), "token");
            return { ok: true, json: async () => ({ ok: true }) };
        }
        assert.equal(url, "/api/chat/messages?room=7");
        requests++;
        return { status: responseStatus, ok: responseStatus === 200, json: async () => ({ messages }) };
    };
    window.eval(
        fs.readFileSync(path.join(__dirname, "../public/assets/js/feature/community-chat.js"), "utf8"),
    );
    const settle = () => new Promise((resolve) => setImmediate(resolve));
    await settle();
    const list = window.document.querySelector("[data-chat-messages]");
    assert.equal(list.querySelectorAll(".chat-msg").length, 200);
    assert.equal(list.querySelector("img"), null, "Message HTML must remain text");
    assert.equal(list.lastChild.querySelector(".chat-text").textContent, messages[199].body);
    assert.equal(list.lastChild.querySelector("[name=message_id]").value, "201");
    assert.equal(list.lastChild.querySelector("[name=csrf_token]").value, "token");
    const original = list.firstChild;
    await timers.shift()();
    await settle();
    assert.equal(list.firstChild, original, "Unchanged messages must preserve the DOM");
    const reason = list.querySelector("[name=reason]");
    reason.focus();
    reason.value = "Draft report";
    messages = [...messages, { id: 202, name: "Member", body: "New message", time: "2026-10-14 12:00:03" }];
    await timers.shift()();
    await settle();
    assert.equal(
        list.querySelector("[name=reason]").value,
        "Draft report",
        "Polling must preserve an active report",
    );
    reason.blur();
    await timers.shift()();
    await settle();
    assert.equal(list.lastChild.querySelector(".chat-text").textContent, "New message");
    responseStatus = 403;
    await timers.shift()();
    await settle();
    assert.equal(timers.length, 0, "Revoked access must stop polling");
    assert.match(window.document.querySelector("[data-chat-status]").textContent, /로그인/);
    assert.equal(requests, 5);
    dom.window.close();
    console.log(
        "Chat regression tests passed: safe text, latest messages, stable DOM, active form, access revocation",
    );
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
