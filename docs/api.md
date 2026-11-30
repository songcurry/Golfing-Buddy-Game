# API

同源 Cookie Session；所有写请求必须携带 `GET /api/me` 返回的 `X-CSRF-TOKEN`。登录、注册、退出会刷新 token。携带 `Accept: application/json`。

成功：`{"message":"操作成功","data":...}`。校验失败 422，未登录 401，无权限 403，不存在 404，CSRF 失效 419，限流 429。错误不保证带 `data`。

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/me` | 当前用户（未登录为 null）和 csrf_token |
| POST | `/api/auth/register` | name、email、password、password_confirmation，可选 position |
| POST | `/api/auth/login` | email、password |
| POST | `/api/auth/logout` | 退出 |
| GET | `/api/games` | city、date（YYYY-MM-DD）、format、intensity、page，可选 scope=mine |
| GET | `/api/games/{id}` | 详情、报名名单、当前用户报名、可操作状态 |
| POST | `/api/games` | 创建球局 |
| POST | `/api/games/{id}/join` | 正式报名或候补 |
| POST | `/api/games/{id}/leave` | 退出并自动递补 |
| POST | `/api/games/{id}/check-ins/{userId}` | 组织者签到 |
| POST | `/api/games/{id}/cancel` | 组织者取消 |
| POST | `/api/games/{id}/finish` | 组织者结束并记录费用、比分 |

创建参数：`title`、`city`、`court_name`、`address`、`format`（half/full）、`intensity`（casual/regular/competitive）、`capacity`（2–100）、`estimated_fee_cents`（非负整数）、`starts_at`、`ends_at`、`signup_deadline`（Unix 毫秒），可选 `description`（纯文本）。

结束参数：`actual_cost_cents`（非负整数），可选 `score_a`、`score_b`（0–999）。所有金额上限为 1,000,000 分。时间显示使用北京时间。

列表返回 `data` 数组及 `meta: {page, per_page, total, last_page}`，固定每页 15 条。公开列表展示仍未结束的 open 球局，报名截止但尚未结束的球局仍可查看；scope=mine 包含自己组织过或曾报名的历史。

用户公开信息包含 ID、昵称、位置；不返回邮箱或密码哈希。注册/登录按 IP 限流 10 次/分钟，写操作按用户限流 60 次/分钟。
