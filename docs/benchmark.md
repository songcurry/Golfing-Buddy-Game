# 并发与 Redis 验证

2026-11-30，本机 PHP 8.2.28、MySQL、Redis 7.2.5；每个报名进程独立启动 Laravel，并使用独立数据库连接。

| 场景 | 并行进程 | 结果 | 本次耗时 |
|---|---:|---|---:|
| 不同球友抢 2 个名额 | 20 | 2 人正式、18 人候补，20 条事件 | 1.121 秒 |
| 同一球友重复报名 | 12 | 1 条报名、1 条业务事件 | 0.567 秒 |
| 两人退出与新球友报名同时发生 | 14 | 正式人数保持 2，已有候补优先递补 | 0.742 秒 |
| Redis 重复 Job | 真实 queue worker | 重复消费同一事件，仅生成 1 条收件箱消息 | 通过 |

这些数据验证当前事务和幂等规则。耗时包含 PHP/Laravel 进程启动，调用的是与 API 相同的业务 Logic；不包含 HTTP、Session、CSRF 或浏览器链路，不能解释为 HTTP QPS、持续吞吐量或线上容量结论。

运行：

```sh
cd backend
BALLMATE_MYSQL_TESTS=1 BALLMATE_CONCURRENCY_TESTS=1 BALLMATE_REDIS_TESTS=1 composer test
```

进程验证使用带随机标记的临时账号和球局，结束时按本次创建的 ID/标记清理。需要已经建表的专用 ballmate 开发库与可用 Redis；默认测试不会启动该组验证。

后续可在专用部署环境中增加多个 PHP-FPM worker、HTTP 压测和 EXPLAIN 分析。当前仍未添加额外查询索引，测试规模不代表大数据下的锁竞争和查询成本。
