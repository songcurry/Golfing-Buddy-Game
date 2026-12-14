let token = "";

export async function adminApi(path, method = "GET", data) {
    if (method !== "GET" && !token) await adminApi("/auth/me");
    const response = await fetch(`/api/admin${path}`, {
        method,
        credentials: "same-origin",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": token,
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
    });
    const body = await response.json().catch(() => ({}));
    if (body.data?.csrf_token) token = body.data.csrf_token;
    if (!response.ok) {
        if (response.status === 401) {
            token = "";
            window.dispatchEvent(
                new CustomEvent("ballmate:admin-unauthorized"),
            );
        }
        if (response.status === 419) await adminApi("/auth/me").catch(() => {});
        if (response.status === 403 && path !== "/auth/me") {
            window.dispatchEvent(new CustomEvent("ballmate:admin-permissions-changed"));
        }
        const message =
            response.status >= 500
                ? "服务暂时不可用，请稍后重试"
                : response.status === 419
                  ? "后台会话已更新，请重试操作"
                  : response.status === 429
                    ? "操作频繁，请稍后再试"
                    : Object.values(body.errors || {}).flat()[0] ||
                      body.message ||
                      "操作失败";
        const error = new Error(message);
        error.status = response.status;
        throw error;
    }
    return body;
}

export const adminSections = [
    { key: "overview", label: "数据概览", permission: "overview", icon: "◫" },
    {
        key: "users",
        label: "球友管理",
        permission: "users",
        icon: "◎",
        endpoint: "/users",
    },
    {
        key: "posts",
        label: "帖子管理",
        permission: "posts",
        icon: "▧",
        endpoint: "/content/post",
    },
    {
        key: "comments",
        label: "评论管理",
        permission: "comments",
        icon: "☷",
        endpoint: "/content/comment",
    },
    {
        key: "games",
        label: "球局管理",
        permission: "games",
        icon: "◷",
        endpoint: "/games",
    },
    {
        key: "groups",
        label: "群聊管理",
        permission: "groups",
        icon: "♧",
        endpoint: "/groups",
    },
    {
        key: "reports",
        label: "举报处理",
        permission: "reports",
        icon: "⚑",
        endpoint: "/reports",
    },
    {
        key: "accounts",
        label: "管理员账号",
        permission: "accounts",
        icon: "◇",
        endpoint: "/accounts",
    },
    {
        key: "roles",
        label: "角色权限",
        permission: "roles",
        icon: "⊞",
        endpoint: "/roles",
    },
    {
        key: "navigation",
        label: "栏目菜单权限",
        permission: "navigation",
        icon: "☷",
        endpoint: "/navigation",
    },
    {
        key: "audit",
        label: "操作日志",
        permission: "audit",
        icon: "≡",
        endpoint: "/audit-logs",
    },
];
export const adminDate = (value) =>
    value
        ? new Intl.DateTimeFormat("zh-CN", {
              timeZone: "Asia/Shanghai",
              year: "numeric",
              month: "2-digit",
              day: "2-digit",
              hour: "2-digit",
              minute: "2-digit",
              hour12: false,
          }).format(new Date(Number(value)))
        : "—";
export const actionLabels = {
    "admin.bootstrap": "初始化后台",
    "admin.login": "管理员登录",
    "admin.password": "修改本人密码",
    "admin.create": "创建管理员",
    "admin.edit": "编辑管理员",
    "role.create": "创建角色",
    "role.edit": "调整角色权限",
    "role.delete": "删除角色",
    "navigation.create": "新增栏目菜单权限",
    "navigation.edit": "修改栏目菜单权限",
    "navigation.delete": "删除栏目菜单权限",
    "user.access": "调整球友权限",
    "content.hide": "下架 / 停用",
    "content.restore": "恢复内容",
    "game.cancel": "取消球局",
    "report.resolve": "处理举报",
};
export const statusLabels = {
    open: "招募中",
    cancelled: "已取消",
    finished: "已结束",
    confirmed: "正式",
    waitlisted: "候补",
    pending: "待处理",
    resolved: "已处理",
    dismissed: "不予处理",
};
export const targetLabels = {
    user: "球友",
    post: "帖子",
    comment: "评论",
    game: "球局",
    group: "群聊",
    report: "举报",
    admin: "管理员",
    role: "角色",
    navigation: "栏目菜单权限",
};
