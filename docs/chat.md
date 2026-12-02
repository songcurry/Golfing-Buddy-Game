# 球友私聊与群聊

入口为侧边栏“球友聊天”、页头聊天图标、手机底部“聊天”，以及帖子作者和球局名单中的“私聊”。页面沿用浅色风格，继续通过 8101 的同源 API 访问。聊天窗口分为会话列表和消息区，手机端在列表与当前会话之间切换。

## 功能与边界

- 私聊双方共用一个会话，重复点击或双方同时发起都会复用原会话；不能给自己发起私聊。
- 群聊包含群主在内最多 50 人，可搜索球友昵称或编号选人建群。群主可以修改群名、邀请成员、移出成员、转让群主和解散群聊。普通成员可以退群；群主需先转让群主才能退出。
- 新成员仅能查看入群后的消息。退群或被移出后无法继续读取和发送，重新入群后以此次入群位置为界；会话列表预览与未读数也遵守这一边界。
- 消息为最多 2000 字的纯文本，保留换行。支持未读数量、已读位置、历史消息翻页、消息发送重试和增量更新。
- 当前聊天窗口每 3 秒增量刷新，会话列表约 9 秒刷新，页面隐藏时停止轮询。使用短 HTTP 请求，无需新增 WebSocket 服务或访问端口。手机/桌面均支持发送；桌面 Enter 发送、Shift + Enter 换行，输入法组词不会触发发送。

## 数据结构与安装

独立模块位于 `backend/app/Modules/Chat`。审阅 `backend/database/sql/upgrade-chat.sql` 后导入，新增 chat_conversations、chat_members、chat_messages 三张表，不修改已有表，不创建 migration/seeder。

私聊去重先按用户 ID 排序锁定双方用户行，再查询或创建会话。所有发送、已读和成员管理操作统一先锁定会话，再锁定成员，避免移出成员与发送消息并发时绕过权限。消息与最新消息指针在同一事务中提交或回滚。

发送请求携带客户端生成的 UUID，同一会话、同一发送者与同一 UUID 重试只产生一条消息；复用 UUID 却改变正文会返回 409。前端增量游标只由消息读取接口推进，发送响应会先合并去重，再读取新增消息，防止漏掉发送期间到达的其他消息。

已读游标只能前进，且必须指向当前会话内、本人入群后可见的消息。发出自己的消息不会自动将尚未读取的对方消息标为已读。前端在消息区滚到底部且页面可见时更新已读；查看旧记录时收到新消息会显示提示。

当前遵循项目主键索引约定，没有额外唯一约束或查询索引；去重保证针对应用 Logic 写入路径。大量会话与消息下，应单独评估成员查询、消息分页、会话排序和相应唯一约束，再审阅添加索引。

## API

全部接口前缀 `/api/chat`，必须登录。写请求使用现有 CSRF。公开球友信息仅返回 id、name、position，聊天内容不会出现在公开页面或站内通知接口。

| 方法 | 路径 | 作用 |
|---|---|---|
| GET | `/players?q=昵称或编号&page=1` | 搜索其他球友，每页 15 条 |
| GET | `/summary` | 本人所有有效会话中的未读消息数 |
| GET | `/conversations?page=1` | 本人会话列表，每页 15 条 |
| GET | `/conversations/{id}` | 本人会话详情、当前成员、未读数 |
| POST | `/direct` | user_id，发起或复用私聊 |
| POST | `/groups` | name、user_ids，创建群聊 |
| GET | `/conversations/{id}/messages` | 最新 30 条，按 ID 正序返回 |
| GET | `/conversations/{id}/messages?before_id=ID` | 读取此前 30 条历史消息 |
| GET | `/conversations/{id}/messages?after_id=ID` | 读取此后最多 100 条；has_more 表示仍有后续消息 |
| POST | `/conversations/{id}/messages` | body、client_id（UUID），发送或重试 |
| POST | `/conversations/{id}/read` | message_id，推进本人已读位置 |
| POST | `/conversations/{id}/members` | user_ids，群主邀请成员 |
| DELETE | `/conversations/{id}/members/{userId}` | 群主移出成员 |
| POST | `/conversations/{id}/leave` | 成员退出群聊 |
| POST | `/conversations/{id}/owner` | user_id，转让群主给当前成员 |
| POST | `/conversations/{id}/name` | name，修改群名 |
| DELETE | `/conversations/{id}` | 群主解散群聊 |

before_id 和 after_id 不能同时传入。消息读取响应的 data 包含 messages、has_more、has_older、before_id、last_id。非成员或已解散会话统一返回 404。读接口每用户每分钟最多 180 次，发送接口每分钟最多 30 次，其余写入沿用每分钟 60 次限制。
