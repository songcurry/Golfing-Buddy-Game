import assert from "node:assert/strict";
import test from "node:test";
import {
    createRegionLoader,
    REGION_DATA_VERSION,
} from "../src/components/address/regions.js";

class Storage {
    entries = new Map();
    get length() {
        return this.entries.size;
    }
    key(index) {
        return [...this.entries.keys()][index] ?? null;
    }
    getItem(key) {
        return this.entries.get(key) ?? null;
    }
    setItem(key, value) {
        this.entries.set(key, value);
    }
    removeItem(key) {
        this.entries.delete(key);
    }
}
const row = (code, name, level, leaf = false) => ({ code, name, level, leaf });
const bootstrap = {
    version: REGION_DATA_VERSION,
    groups: {
        "": [row("44", "广东省", 1)],
        44: [row("4401", "广州市", 2)],
        4401: [row("440117", "从化区", 3)],
    },
};
const subtree = {
    version: REGION_DATA_VERSION,
    groups: {
        440117: [row("440117111", "太平镇", 4)],
        440117111: [row("440117111203", "钱岗村委会", 5, true)],
    },
};
function requestLog() {
    const calls = [];
    return {
        calls,
        request: async (url) => {
            calls.push(url);
            return {
                data: structuredClone(
                    url === "/regions/bootstrap" ? bootstrap : subtree,
                ),
            };
        },
    };
}

test("first five-level path makes two requests; provinces, cities, towns and villages reuse bundles", async () => {
    const { calls, request } = requestLog();
    const loader = createRegionLoader({ request, storage: new Storage() });
    for (const code of [
        "",
        "44",
        "4401",
        "440117",
        "440117111",
        "440117111203",
    ]) {
        const items = await loader.load(code);
        assert.equal(items.length, code.length === 12 ? 0 : 1);
    }
    assert.deepEqual(calls, [
        "/regions/bootstrap",
        "/regions/subtree?parent_code=440117",
    ]);
    assert.equal(loader.peek("440117111")[0].name, "钱岗村委会");
});

test("a page reload restores persisted bundles with no network requests", async () => {
    const storage = new Storage();
    const { request } = requestLog();
    const first = createRegionLoader({ request, storage });
    await first.load();
    await first.load("440117");
    const next = createRegionLoader({
        storage,
        request: () => assert.fail("Cached data must not request again"),
    });
    assert.equal((await next.load())[0].name, "广东省");
    assert.equal((await next.load("4401"))[0].name, "从化区");
    assert.equal((await next.load("440117111"))[0].name, "钱岗村委会");
});

test("concurrent reads of towns and villages share the same pending county request", async () => {
    const { calls, request } = requestLog();
    const loader = createRegionLoader({ request, storage: null });
    const [towns, villages] = await Promise.all([
        loader.load("440117"),
        loader.load("440117111"),
    ]);
    assert.equal(calls.length, 1);
    assert.equal(towns[0].name, "太平镇");
    assert.equal(villages[0].name, "钱岗村委会");
});

test("expired persistent cache is fetched again", async () => {
    let clock = 1000;
    const storage = new Storage();
    const { calls, request } = requestLog();
    const first = createRegionLoader({ request, storage, now: () => clock });
    await first.load();
    clock += 86400001;
    const next = createRegionLoader({ request, storage, now: () => clock });
    await next.load("44");
    assert.equal(calls.length, 2);
});

test("network failure and wrong dataset version do not poison retry cache", async () => {
    let attempts = 0;
    const loader = createRegionLoader({
        storage: new Storage(),
        request: async () => {
            attempts++;
            if (attempts === 1) throw new Error("offline");
            return {
                data:
                    attempts === 2
                        ? { ...bootstrap, version: "old-version" }
                        : bootstrap,
            };
        },
    });
    await assert.rejects(loader.load(), /offline/);
    await assert.rejects(loader.load(), /地址库响应/);
    assert.equal((await loader.load())[0].name, "广东省");
    assert.equal(attempts, 3);
});

test("blocked or full browser storage still allows in-memory reuse", async () => {
    const blocked = {
        get length() {
            throw new Error("storage blocked");
        },
        getItem() {
            throw new Error("storage blocked");
        },
        removeItem() {
            throw new Error("storage blocked");
        },
    };
    const full = new Storage();
    full.setItem = () => {
        throw new Error("quota exceeded");
    };
    for (const storage of [blocked, full]) {
        const { calls, request } = requestLog();
        const loader = createRegionLoader({ request, storage });
        await loader.load();
        await loader.load("44");
        assert.equal(calls.length, 1);
    }
});

test("malformed persistent values are ignored and fetched again", async () => {
    const storage = new Storage();
    const { calls, request } = requestLog();
    await createRegionLoader({ request, storage }).load();
    storage.setItem(storage.key(0), "{broken json");
    const next = createRegionLoader({ request, storage });
    assert.equal((await next.load())[0].name, "广东省");
    assert.equal(calls.length, 2);
});

test("persistent county cache stays bounded without touching other application data", async () => {
    const storage = new Storage();
    storage.setItem("other-application", "keep");
    const loader = createRegionLoader({
        storage,
        request: async (url) => {
            if (url === "/regions/bootstrap") return { data: bootstrap };
            const parent = new URL("http://local" + url).searchParams.get(
                "parent_code",
            );
            return {
                data: {
                    version: REGION_DATA_VERSION,
                    groups: { [parent]: [] },
                },
            };
        },
    });
    await loader.load();
    for (let index = 0; index < 12; index++)
        await loader.load(String(440100 + index));
    assert.equal(storage.length, 10); // bootstrap + eight counties + unrelated data
    assert.equal(storage.getItem("other-application"), "keep");
});
