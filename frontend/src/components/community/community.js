export const categories = {
    court: "球场推荐",
    daily: "篮球日常",
    tips: "经验分享",
};
export const postDate = (timestamp) =>
    new Intl.DateTimeFormat("zh-CN", {
        timeZone: "Asia/Shanghai",
        month: "numeric",
        day: "numeric",
    }).format(new Date(timestamp));
export const countText = (value) =>
    value >= 10000 ? `${(value / 10000).toFixed(1)}万` : String(value || 0);
