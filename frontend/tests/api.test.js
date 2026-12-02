import assert from "node:assert/strict";
import { test } from "node:test";

test("expired player sessions notify the app and acquire a fresh token before the next write", async (t) => {
    const originalWindow = globalThis.window;
    const events = [],
        requests = [];
    globalThis.window = { dispatchEvent: (event) => events.push(event) };
    t.after(() => {
        if (originalWindow === undefined) delete globalThis.window;
        else globalThis.window = originalWindow;
    });
    const responses = [
        { data: { csrf_token: "old-token" } },
        { message: "账号已停用，请联系管理员" },
        { data: { csrf_token: "new-token" } },
        { data: { id: 1 } },
    ];
    t.mock.method(globalThis, "fetch", async (url, options) => {
        requests.push({ url, options });
        const body = responses.shift();
        return new Response(JSON.stringify(body), {
            status: requests.length === 2 ? 401 : 200,
        });
    });
    const { api } = await import("../src/api.js?expired-session-test");
    await assert.rejects(api("/reports", "POST", { reason: "test" }), {
        status: 401,
        message: "账号已停用，请联系管理员",
    });
    assert.equal(
        requests.length,
        2,
        "The failed write must not be retried automatically",
    );
    assert.equal(events.length, 1);
    assert.equal(events[0].type, "ballmate:session-expired");
    assert.equal(events[0].detail.message, "账号已停用，请联系管理员");
    await api("/auth/login", "POST", {
        email: "test@example.invalid",
        password: "test",
    });
    assert.equal(requests[2].url, "/api/me");
    assert.equal(requests[3].options.headers["X-CSRF-TOKEN"], "new-token");
});
