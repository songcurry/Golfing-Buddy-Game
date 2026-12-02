# 五级地址库

发布/编辑球局与社区发帖共用地址选择组件，可依次选择省、市、区县、乡镇街道、村社区。修改上级时会清空下级选择；城市自动填写，可手动修改。选择后可补充门牌和集合入口，也支持完整地址手动输入。

地区名称和补充地址合并保存到现有 `address`，城市保存到 `city`，兼容旧球局和帖子。编辑已有球局时尝试从完整地址恢复级联路径；不符合地址库的旧地址保留为手动地址。市辖区、省直辖县等统计分组不重复拼接到详细地址。

## 批量加载与浏览器缓存

首次打开一次取回全部省、市、区县（3,351 条），选择省、市直接在本地展开。首次选定区县时一次取回其全部镇街和村社区，之后选择镇、村不再请求接口。因此首次走完一条五级路径共 2 次地址请求。

数据同时保存在内存和 localStorage，有效结果保留 24 小时，空区县结果 60 秒。刷新页面仍可复用有效缓存；缓存带数据版本，最多保留 8 个区县，旧数据淘汰。不会存储用户填写的门牌或个人位置，浏览器禁止存储或空间已满时仍支持内存缓存和正常选择。

同一批数据的并发加载共用一个请求，失败不缓存。缓存命中时同步更新选项；加载下级时不锁定已经可用的上级控件。快速切换会丢弃旧选择对应的异步 UI 更新，防止下级被过期响应覆盖。

## 数据来源与范围

- 数据源：[modood/Administrative-divisions-of-China](https://github.com/modood/Administrative-divisions-of-China)，固定提交 `c49d495b40ac73eb1a66f6eeae5f8fd10696f035`，WTFPL-2.0；许可证随数据保存在 `backend/database/sql/regions-LICENSE.txt`。
- 源数据时点为 **2023-06-30**，不是 2026 年的现行区划快照。覆盖大陆 31 个省级地区、342 个地级分组、2,978 个区县、41,352 个乡镇街道和 620,573 个村居，共 **665,276** 条；不含港澳台完整地址。
- 新设、改名和未收录地点可手动填写；地址选择不代表地图坐标。社区球场位置仍需在地图上单独标记。
- 数据源哈希、版本、行数及 SQL 压缩包哈希保存在 `regions-2023.manifest.json`。构建脚本会验证代码长度、唯一性、上级存在及各级预期行数。

## MySQL 与 Redis

`address_regions` 存储每个地区的代码、父级代码、名称、级别、下级标记、数据版本和标准毫秒时间字段。代码始终作为字符串处理，避免村级 12 位代码的类型问题。

`GET /api/regions?parent_code=代码` 先查询 Redis 的 cache 连接。未命中时按父级代码从 MySQL 读取、按代码排序，再写入 Redis：

- Key：`regions:2023-06-30-v1:children:父级代码`，省份列表的父级为 `root`；另有项目与 cache 前缀。
- 批量 Key：`regions:2023-06-30-v1:bootstrap` 和 `regions:2023-06-30-v1:subtree:区县代码`，同样先查 Redis，未命中才从 MySQL 批量读取。
- 有结果缓存 24 小时；无下级/未知代码的空结果缓存 60 秒。
- Redis 连接或写入失败时记录异常，仍可直接读取 MySQL。MySQL 查询失败不会被伪装为空列表。
- 数据更新需同步更新数据包、数据库版本、`RegionLogic::DATA_VERSION` 和前端 `REGION_DATA_VERSION`，新版本使用新的 Redis 与浏览器缓存空间。手动改动本版本数据时，应清理对应查询和批量缓存；浏览器旧数据最多保留 24 小时。勿清空共享 Redis。

沿用项目 SQL 规范，当前只创建主键，没有额外索引。冷缓存查询会扫描父级字段；数据量约 66 万行，部署前建议另行审阅 `parent_code` / `data_version` 的查询索引。缓存命中时不查询 MySQL。

## 安装与重建

在后端目录执行：

```sh
php scripts/import-regions.php ballmate
```

参数必须与 `.env` 中数据库名一致。脚本仅在表不存在时执行 `upgrade-regions.sql`，只向空表导入；数据写入事务全部成功且行数一致才提交，重复安装不会追加数据。没有 Migration、Seeder 或启动时自动建表。

也可以自行审阅并依次导入 `upgrade-regions.sql` 与解压后的 `regions-2023.sql.gz`。重建压缩 SQL：从固定提交下载 dist 下 provinces、cities、areas、streets、villages 五个 CSV 后，在项目根目录运行：

```sh
python3 scripts/build-region-sql.py CSV所在目录 backend/database/sql
```

## API

公开只读接口 `GET /api/regions` 返回省份。`parent_code` 可省略，或传 2、4、6、9、12 位数字字符串。返回：

```json
{"message":"操作成功","data":{"items":[{"code":"4401","name":"广州市","level":2,"leaf":false}],"version":"2023-06-30-v1"}}
```

传统接口每次只返回直属下级。村社区、没有下级的地区或未知代码返回空 items，格式非法返回 422。所有地址接口共用每 IP 每分钟 120 次查询限制。

| 接口 | 返回范围 |
|---|---|
| `GET /api/regions/bootstrap` | 所有省、市、区县，data.groups 按父级代码分组，省份对应空字符串键 |
| `GET /api/regions/subtree?parent_code=440117` | 指定区县的全部镇街及村社区，data.groups 按父级代码分组；必须传 6 位区县代码 |

批量响应包含 `data.version`，每个地区仍为 code、name、level、leaf。未知区县返回其代码对应的空数组；不会一次向前端传输全部 66 万条数据。
