# API

社区发帖、图片、地图、评论、点赞与收藏接口见 [社区接口](community.md)。

私聊、群聊、未读和成员管理接口见 [聊天接口](chat.md)。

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
| POST | `/api/games/{id}` | 组织者编辑球局与改期 |
| POST | `/api/games/{id}/join` | 正式报名或候补 |
| POST | `/api/games/{id}/leave` | 退出并自动递补 |
| POST | `/api/games/{id}/check-ins/{userId}` | 组织者签到 |
| POST | `/api/games/{id}/cancel` | 组织者取消 |
| POST | `/api/games/{id}/finish` | 组织者结束并记录费用、比分 |

创建参数：`title`、`city`、`court_name`、`address`、`format`（half/full）、`intensity`（casual/regular/competitive）、`capacity`（2–100）、`estimated_fee_cents`（非负整数）、`starts_at`、`ends_at`、`signup_deadline`（Unix 毫秒），可选 `description`（纯文本）。

编辑使用完整创建参数，并必须带上最近一次详情中的 `updated_at`；成功返回 `data: {id, updated_at}`。组织者只能编辑仍为 open、尚未开打且无人签到的球局，详情提供 `can_edit`。`updated_at` 不匹配返回 **409**，客户端应重新加载详情再编辑，不能自动用旧草稿覆盖新版本。原样保存不改变版本或产生通知。

编辑保留报名和候补顺序；名额不能少于当前正式人数，增加名额时按候补先后自动递补。开打必须晚于现在，结束必须晚于开打，报名截止不能晚于开打。原有已过期的截止时间可原样保留；主动调整截止时间时必须选未来时间，因此可显式重新开放报名。

有效修改会为当前正式与候补球友登记 `game_updated` 站内通知，扩容递补另发 `signup_promoted`。这些消息沿用异步投递机制。改期前尚未发送的开打提醒会失效，新开打时间进入提前 30 分钟窗口后重新登记提醒。

结束参数：`actual_cost_cents`（非负整数），可选 `score_a`、`score_b`（0–999）。所有金额上限为 1,000,000 分。时间显示使用北京时间。

列表返回 `data` 数组及 `meta: {page, per_page, total, last_page}`，固定每页 15 条。公开列表展示仍未结束的 open 球局，报名截止但尚未结束的球局仍可查看；scope=mine 包含自己组织过或曾报名的历史。

用户公开信息包含 ID、昵称、位置；不返回邮箱或密码哈希。注册/登录按 IP 限流 10 次/分钟，写操作按用户限流 60 次/分钟。


## 球员中心、通知与分队

| 方法 | 路径 | 说明 |
|---|---|---|
| GET | `/api/player-center` | 当前球员档案、出勤统计和最近 5 场球局 |
| POST | `/api/player-profile` | 更新本人档案 |
| GET | `/api/notifications` | 当前用户收件箱，page；可选 unread=1 |
| GET | `/api/notifications/summary` | 当前用户 unread_count |
| POST | `/api/notifications/{id}/read` | 标为已读，重复调用保留首次时间 |
| POST | `/api/notifications/read-all` | 当前已有通知全部已读 |
| GET | `/api/games/{id}/lineup` | 分队快照及 is_stale；公开可读，无快照返回 null |
| POST | `/api/games/{id}/balance-teams` | 组织者生成或更新分队 |
| GET | `/api/games/{id}/deliveries` | 组织者查看投递数量与最近 10 条失败记录 |
| POST | `/api/games/{id}/deliveries/{eventId}/retry` | 组织者对本球局失败通知安排重试 |

档案参数：name、position、height_cm（130–230）、skill_level（1–5），可选 city、jersey_number（1–3 位数字字符串）、bio（最多 300 字）。身高和球技属于球友自报信息，分队仅作为参考。

出勤率仅统计已结束球局中的正式报名；取消球局、候补及提前退出不进入分母。累计费用按实际签到的已结束球局计算，沿用整数 AA 分摊规则。

通知在业务事务内登记，异步投递后才出现在收件箱。重复消费不会产生重复通知。投递管理接口不返回内部异常或其他球友的私人资料。

## 五级地址查询

公开接口 `GET /api/regions?parent_code=上级代码`，省略父级时返回省份。每次返回直属下级 `data.items`（code、name、level、leaf）和 data.version；支持省、市、区县、镇街、村社区五级。先读 Redis，未命中再查 MySQL 并缓存；完整安装、缓存与数据范围见 [地址库说明](regions.md)。

前端使用 `GET /api/regions/bootstrap` 一次加载省市区，使用 `GET /api/regions/subtree?parent_code=6位区县代码` 加载该区县的镇村。批量响应为 `data.groups`（父级代码到地区数组的映射）与 `data.version`，浏览器按版本缓存 24 小时。

## 独立管理后台与举报

后台独立账号、Cookie 与角色权限见 [管理后台说明](admin.md)。以下后台路径统一以 `/api/admin` 开头，后台列表固定每页 20 条；普通球友登录态不能访问后台资源。

| 方法 | 后台路径 | 参数与说明 |
| --- | --- | --- |
| GET | `/auth/me` | 当前管理员、管理选项、后台 CSRF token；未登录时 admin 为 null |
| POST | `/auth/login` | username、password；独立后台账号登录 |
| POST | `/auth/logout` | 退出后台，不影响前台会话 |
| POST | `/auth/password` | current_password、password、password_confirmation；成功后需重新登录 |
| GET | `/overview` | 统计、7 天趋势、待处理举报与有权限的操作记录 |
| GET | `/users`、`/users/{id}` | 列表支持 q、status=active/suspended |
| POST | `/users/{id}` | name、position、is_suspended、denied_features 数组、reason、updated_at、access_version |
| GET | `/content/{type}`、`/content/{type}/{id}` | type=post/comment；列表支持 q、visibility=visible/hidden、user_id |
| POST | `/content/{type}/{id}` | is_hidden、reason、control_version；下架或恢复 |
| GET | `/posts/{id}/images/{index}` | 受内容权限保护的帖子照片，包含后台下架内容 |
| GET | `/games`、`/games/{id}` | 列表支持 q、status=open/cancelled/finished |
| POST | `/games/{id}/cancel` | reason、updated_at；取消球局并登记通知 |
| GET | `/groups`、`/groups/{id}` | 列表支持 q、visibility；详情包含成员，不含消息正文 |
| POST | `/groups/{id}` | is_hidden、reason、control_version；停用或恢复群聊 |
| GET | `/reports`、`/reports/{id}` | 列表支持 q、status、target_type、target_id；详情保留举报人公开资料 |
| POST | `/reports/{id}` | status=resolved/dismissed、resolution_note、updated_at |
| GET | `/accounts` | 超级管理员可查；支持 q |
| POST | `/accounts`、`/accounts/{id}` | username、name、role、is_on、reason；创建必填密码及确认，编辑必填 updated_at，重置密码时带密码及确认 |
| GET | `/audit-logs` | q、action、target_type、target_id，可组合精确过滤 |

管理员角色为 owner、admin、moderator；功能权限代码由 `/auth/me` 的 `metadata.features` 提供。管理修改版本冲突返回 409，不能用旧版本自动覆盖；用户自行删除的内容返回 404。后台登录限流 8 次/分钟，读取 120 次/分钟，写入 45 次/分钟，按 IP 计数。

前台 `POST /api/reports` 使用普通球友会话与 CSRF token，参数为 `target_type`（post/comment/game/group）、`target_id` 和 4–500 字 `reason`。只能举报自己可访问的对象；群聊必须是成员。成功返回 `data: {id, duplicate}`，同一用户对同一对象的待处理举报重复提交返回原编号。
