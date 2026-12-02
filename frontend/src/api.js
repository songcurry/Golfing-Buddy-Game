let csrfToken = "";

export async function api(path, method = "GET", data) {
    if (method !== "GET" && !csrfToken) await api("/me");
    const response = await fetch(`/api${path}`, {
        method,
        credentials: "same-origin",
        headers: {
            Accept: "application/json",
            ...(data instanceof FormData
                ? {}
                : { "Content-Type": "application/json" }),
            "X-CSRF-TOKEN": csrfToken,
        },
        ...(data === undefined
            ? {}
            : { body: data instanceof FormData ? data : JSON.stringify(data) }),
    });
    const body = await response.json().catch(() => ({}));
    if (body.data?.csrf_token) csrfToken = body.data.csrf_token;
    if (!response.ok) {
        if (response.status === 401) {
            csrfToken = "";
            window.dispatchEvent(
                new CustomEvent("ballmate:session-expired", {
                    detail: {
                        message: body.message || "登录已失效，请重新登录",
                    },
                }),
            );
        }
        if (response.status === 419) {
            const session = await fetch("/api/me", {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            })
                .then((r) => r.json())
                .catch(() => null);
            if (session?.data?.csrf_token) csrfToken = session.data.csrf_token;
        }
        const message =
            response.status >= 500
                ? "服务暂时不可用，请稍后重试"
                : response.status === 413
                  ? "照片总大小超过服务器限制，请减少照片后重试"
                  : response.status === 419
                    ? "页面会话已更新，请重试刚才的操作"
                    : response.status === 429
                      ? "操作有点频繁，请稍后再试"
                      : Object.values(body.errors || {}).flat()[0] ||
                        body.message ||
                        "操作失败，请重试";
        const error = new Error(message);
        error.status = response.status;
        throw error;
    }
    return body;
}
