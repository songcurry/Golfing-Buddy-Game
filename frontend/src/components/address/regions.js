import { api } from "../../api.js";

export const REGION_DATA_VERSION = "2023-06-30-v1";
const CACHE_PREFIX = `ballmate:regions:${REGION_DATA_VERSION}:v2:`;
const COUNTY_LIMIT = 8;
const codePattern = /^(?:[0-9]{2}|[0-9]{4}|[0-9]{6}|[0-9]{9}|[0-9]{12})$/;

function browserStorage() {
    try {
        return typeof window === "undefined" ? null : window.localStorage;
    } catch {
        return null;
    }
}

function validGroups(groups) {
    return (
        groups &&
        typeof groups === "object" &&
        !Array.isArray(groups) &&
        Object.entries(groups).every(
            ([parent, rows]) =>
                (parent === "" || codePattern.test(parent)) &&
                Array.isArray(rows) &&
                rows.every(
                    (row) =>
                        row &&
                        typeof row.code === "string" &&
                        codePattern.test(row.code) &&
                        typeof row.name === "string" &&
                        row.name.length > 0 &&
                        row.name.length <= 80 &&
                        Number.isInteger(row.level) &&
                        row.level >= 1 &&
                        row.level <= 5 &&
                        typeof row.leaf === "boolean",
                ),
        )
    );
}

export function createRegionLoader({
    request = api,
    storage = browserStorage(),
    now = Date.now,
} = {}) {
    const bundles = new Map(),
        requests = new Map();
    const keyFor = (parent) =>
        parent.length < 6 ? "bootstrap" : `subtree:${parent.slice(0, 6)}`;

    function cached(key) {
        let entry = bundles.get(key);
        if (!entry && storage) {
            try {
                entry = JSON.parse(storage.getItem(CACHE_PREFIX + key));
                if (
                    !entry ||
                    entry.version !== REGION_DATA_VERSION ||
                    !validGroups(entry.groups)
                )
                    entry = null;
            } catch {
                entry = null;
            }
        }
        if (
            !entry ||
            !Number.isFinite(entry.expires) ||
            entry.expires <= now()
        ) {
            bundles.delete(key);
            try {
                storage?.removeItem(CACHE_PREFIX + key);
            } catch {}
            return undefined;
        }
        bundles.delete(key);
        bundles.set(key, entry);
        return entry.groups;
    }

    function remember(key, data) {
        const nonempty = Object.values(data.groups).some((rows) => rows.length);
        const entry = {
            ...data,
            expires: now() + (nonempty ? 86400000 : 60000),
        };
        bundles.set(key, entry);
        const countyKeys = [...bundles.keys()].filter(
            (item) => item !== "bootstrap",
        );
        while (countyKeys.length > COUNTY_LIMIT)
            bundles.delete(countyKeys.shift());
        if (!storage) return;
        try {
            const saved = [];
            for (let index = 0; index < storage.length; index++) {
                const candidate = storage.key(index);
                if (
                    candidate?.startsWith(CACHE_PREFIX + "subtree:") &&
                    candidate !== CACHE_PREFIX + key
                ) {
                    let expires = 0;
                    try {
                        expires =
                            JSON.parse(storage.getItem(candidate))?.expires ||
                            0;
                    } catch {}
                    saved.push({ key: candidate, expires });
                }
            }
            saved.sort((a, b) => a.expires - b.expires);
            const allowed =
                key === "bootstrap" ? COUNTY_LIMIT : COUNTY_LIMIT - 1;
            while (saved.length > allowed)
                storage.removeItem(saved.shift().key);
            try {
                storage.setItem(CACHE_PREFIX + key, JSON.stringify(entry));
            } catch {
                if (saved.length) storage.removeItem(saved.shift().key);
                storage.setItem(CACHE_PREFIX + key, JSON.stringify(entry));
            }
        } catch {
            /* Private browsing or a full storage must not prevent address selection. */
        }
    }

    function peek(parent = "") {
        if (parent.length === 12) return [];
        return cached(keyFor(parent))?.[parent];
    }

    async function load(parent = "") {
        if (parent !== "" && !codePattern.test(parent))
            throw new Error("地区代码格式不正确");
        const hit = peek(parent);
        if (hit !== undefined) return hit;
        const key = keyFor(parent);
        if (!requests.has(key)) {
            const endpoint =
                key === "bootstrap"
                    ? "/regions/bootstrap"
                    : `/regions/subtree?parent_code=${parent.slice(0, 6)}`;
            requests.set(
                key,
                request(endpoint)
                    .then(({ data }) => {
                        if (
                            data?.version !== REGION_DATA_VERSION ||
                            !validGroups(data.groups) ||
                            !Object.hasOwn(
                                data.groups,
                                key === "bootstrap" ? "" : parent.slice(0, 6),
                            )
                        )
                            throw new Error(
                                "地址库响应格式不正确，请刷新后重试",
                            );
                        remember(key, data);
                        return data.groups;
                    })
                    .finally(() => requests.delete(key)),
            );
        }
        return (await requests.get(key))[parent] || [];
    }

    return { load, peek };
}

const loader = createRegionLoader();
export const loadRegions = loader.load;
export const peekRegions = loader.peek;

export const virtualRegion = (name) =>
    ["市辖区", "县", "省直辖县级行政区划", "自治区直辖县级行政区划"].includes(
        name,
    );

export function addressPrefix(path) {
    return path
        .map((region) => region.name)
        .filter(
            (name, index, names) =>
                !virtualRegion(name) && names.indexOf(name) === index,
        )
        .join(" ");
}

export function regionCity(path) {
    if (path.length < 2) return "";
    const name = virtualRegion(path[1].name)
        ? path[0].name.endsWith("市")
            ? path[0].name
            : path[2]?.name || ""
        : path[1].name;
    return name.replace(/市$/, "");
}
