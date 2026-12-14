const editPermissions = {
    users: "users.edit",
    posts: "posts.edit",
    comments: "comments.edit",
    games: "games.cancel",
    groups: "groups.edit",
    reports: "reports.resolve",
    accounts: "accounts.edit",
};

export function canEdit(account, kind, row = null) {
    const action = kind === "accounts" && !row ? "accounts.create" : editPermissions[kind];
    if (!action || !can(account, kind) || !can(account, action)) return false;
    if (kind === "games" && row?.status !== "open") return false;
    if (kind === "reports" && row?.status !== "pending") return false;
    return true;
}

export function can(account, capability) {
    return (account?.capabilities ?? account?.permissions ?? []).includes(capability);
}

export function flattenNavigation(tree, sections) {
    return tree.flatMap((node) => node.kind === "column"
        ? flattenNavigation(node.children || [], sections)
        : [{ ...sections.find((section) => section.key === node.key), ...node }]);
}

export function visibleSections(sections, account) {
    return sections.filter((section) => account?.permissions?.includes(section.permission));
}

export function permittedSection(sections, account, active) {
    const visible = visibleSections(sections, account);
    return visible.some((section) => section.key === active) ? active : visible[0]?.key || "";
}
