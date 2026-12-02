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
export function createUuid() {
    if (typeof crypto.randomUUID === "function") return crypto.randomUUID();
    // getRandomValues also works on local-network HTTP pages.
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, "0"),
    ).join("");
    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join("-");
}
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
export function toDateTimeInput(ms) {
    const parts = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Shanghai",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        hourCycle: "h23",
    }).formatToParts(new Date(Number(ms)));
    const value = (type) => parts.find((part) => part.type === type).value;
    return `${value("year")}-${value("month")}-${value("day")} ${value("hour")}:${value("minute")}`;
}
