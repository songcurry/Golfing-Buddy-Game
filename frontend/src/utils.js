export const labels = {
    half: "半场",
    full: "全场",
    casual: "轻松投篮",
    regular: "日常对抗",
    competitive: "认真竞技",
    open: "招募中",
    finished: "已结束",
    cancelled: "已取消",
    confirmed: "已报名",
    waitlisted: "候补中",
};
export const money = (cents) =>
    (Number(cents || 0) / 100).toFixed(2).replace(/\.00$/, "");
export const formatTime = (ms, timeOnly = false) =>
    new Intl.DateTimeFormat("zh-CN", {
        timeZone: "Asia/Shanghai",
        ...(timeOnly
            ? {}
            : { month: "numeric", day: "numeric", weekday: "short" }),
        hour: "2-digit",
        minute: "2-digit",
        hour12: false,
    }).format(new Date(Number(ms)));
export const gameStatus = (game) =>
    game.status !== "open"
        ? labels[game.status]
        : Date.now() >= game.signup_deadline
          ? "报名截止"
          : game.confirmed_count >= game.capacity
            ? "可候补"
            : "招募中";
export function tomorrow() {
    const parts = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Shanghai",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).formatToParts(new Date(Date.now() + 86400000));
    return ["year", "month", "day"]
        .map((type) => parts.find((part) => part.type === type).value)
        .join("-");
}
export const toMilliseconds = (text) =>
    new Date(`${text.replace(" ", "T")}+08:00`).getTime();
