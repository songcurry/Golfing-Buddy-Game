# 球友社区

社区采用浅色图片瀑布流，PC 宽屏每行 5 列、列表与内容区左右对齐，手机端双列；提供球场推荐、篮球日常、经验分享三个分类。所有人可浏览帖子和评论；登录后可发帖、评论、点赞、收藏，在“我的收藏”和“我的帖子”查看个人内容。详情页提供照片切换、正文、球场地图和评论分页，手机端使用单列详情与固定底部互动栏。

## 安装

在已有 schema.sql、upgrade-v2.sql 的基础上，单独审阅并导入 `backend/database/sql/upgrade-community.sql`，新增 community_posts、community_comments、community_reactions 三张表。项目不自动建表，不使用 migration 或 seeder。

照片通过带 Session 与 CSRF 的 multipart 请求上传。最多 6 张，仅支持 JPG、PNG、WebP，每张不超过 5 MB，单边不超过 8000 像素。PHP 需要 fileinfo，测试生成照片需要 GD；运行服务器应设置 `upload_max_filesize=5M`、`post_max_size=32M`，反向代理也需允许至少 32 MB 请求体。文件保存在本地磁盘的 `storage/app/private/community/`，通过校验帖子状态的图片接口访问，不需要 storage:link。

备份时同时保留数据库和照片目录。多实例部署需让各实例访问同一图片存储；当前实现使用本地磁盘。

## 位置

球场推荐必须填写城市、球场名称、详细地址，并在地图上标记位置。其他分类可不带球场位置。地图支持点击选点、标记地图中心、输入已知坐标和用户主动请求浏览器定位。没有主动点击时不请求设备位置；选中的位置随帖子公开。

地图使用 Leaflet 1.9.4 与 OpenStreetMap 瓦片，坐标使用 WGS84。瓦片加载依赖网络，失败时显示提示并保留选点、坐标输入和文本地址。可以使用前端环境变量 `VITE_MAP_TILE_URL`、`VITE_MAP_ATTRIBUTION` 替换兼容的瓦片源；更换时填写对应版权信息。保持可见署名，不提供瓦片批量下载或离线预取。参考 [Leaflet 文档](https://leafletjs.com/reference-1.9.4.html)、[OSM 瓦片使用规则](https://operations.osmfoundation.org/policies/tiles/)。

## API

前缀 `/api/community`，写请求沿用 Cookie Session、`X-CSRF-TOKEN` 和现有写接口限流。公开作者信息只有 id、name、position；不返回邮箱、密码或磁盘文件名。

| 方法 | 路径 | 参数与作用 |
|---|---|---|
| GET | `/posts` | category、city、q、page；可选 scope=mine/saved（需登录），每页 15 条，按新发布排序 |
| GET | `/posts/{id}` | 正文、图片地址/尺寸、地图坐标、评论/赞/收藏数和本人状态 |
| POST | `/posts` | multipart：category、title、content，可选 images[0]…images[5]、city、court_name、address、latitude、longitude |
| DELETE | `/posts/{id}` | 作者软删除自己的帖子 |
| GET | `/posts/{id}/images/{index}` | 0–5 号照片，帖子不可见时返回 404 |
| GET | `/posts/{id}/comments` | page，每页 15 条，最新评论在前 |
| POST | `/posts/{id}/comments` | content，1–500 字纯文本 |
| DELETE | `/posts/{id}/comments/{commentId}` | 仅评论作者可删除，必须属于指定帖子 |
| POST | `/posts/{id}/likes` | active=true/false，设置或取消点赞 |
| POST | `/posts/{id}/favorites` | active=true/false，设置或取消收藏 |

分类值为 court、daily、tips；标题 2–80 字，正文 1–5000 字，城市/球场/地址上限分别为 40/80/160 字。经纬度成对提交，纬度限制在地图可显示的 -85 至 85 度，经度 -180 至 180 度。

## 数据一致性

点赞、收藏、评论和删除统一先锁定帖子行，再读取或写入子记录。互动使用明确的 active 值，重复请求复用同一条记录，取消后重新点亮恢复原记录。点赞和收藏独立计数，计数从有效记录查询，不在帖子中冗余累加。用户 ID 由登录状态确定，不接受前端指定作者。

帖子和评论均软删除。帖子删除后，其评论、照片、点赞、收藏入口都返回 404，“我的收藏”也不展示该帖；原图片文件和子记录保留，供后续数据恢复或归档使用。数据库事务失败时清理本次已写入的照片；进程在上传与建帖之间被强制结束仍可能遗留孤立文件，后续可增加定期归档清理。

本轮不新增索引，沿用当前建表约定。后续数据量增长时应单独评估帖子列表、评论分页及互动唯一约束，并在清理历史重复数据后审阅添加。
