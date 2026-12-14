import test from "node:test";
import assert from "node:assert/strict";
import { canEdit, permittedSection, visibleSections } from "../src/permissions.js";
import { adminSections } from "../src/api.js";

test("a role without overview opens its first permitted menu", () => {
    const account = { permissions: ["comments", "comments.edit"] };
    assert.deepEqual(visibleSections(adminSections, account).map((section) => section.key), ["comments"]);
    assert.equal(permittedSection(adminSections, account, "overview"), "comments");
    assert.equal(permittedSection(adminSections, { permissions: [] }, "comments"), "");
});

test("removing a current menu moves navigation to a permitted page", () => {
    const account = { permissions: ["reports"] };
    assert.equal(permittedSection(adminSections, account, "posts"), "reports");
    assert.equal(permittedSection(adminSections, account, "reports"), "reports");
});

test("read access and orphan operations never expose editing controls", () => {
    for (const [kind, action] of Object.entries({ users: "users.edit", posts: "posts.edit", comments: "comments.edit", games: "games.cancel", groups: "groups.edit", reports: "reports.resolve" })) {
        const row = { status: kind === "games" ? "open" : "pending" };
        assert.equal(canEdit({ permissions: [kind] }, kind, row), false);
        assert.equal(canEdit({ permissions: [action] }, kind, row), false);
        assert.equal(canEdit({ permissions: [kind, action] }, kind, row), true);
    }
});

test("closed games and resolved reports remain read only with operation permissions", () => {
    assert.equal(canEdit({ permissions: ["games", "games.cancel"] }, "games", { status: "finished" }), false);
    assert.equal(canEdit({ permissions: ["reports", "reports.resolve"] }, "reports", { status: "resolved" }), false);
});

test("creating and editing administrator accounts use distinct operations", () => {
    const account = { permissions: ["accounts", "accounts.create"] };
    assert.equal(canEdit(account, "accounts"), true);
    assert.equal(canEdit(account, "accounts", { id: 1 }), false);
});
