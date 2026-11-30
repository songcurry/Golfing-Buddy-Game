# 球友局 · 简历项目描述

更新日期：2026-11-30。面向 PHP 后端岗位，依据当前项目代码与验证记录维护。

## 可直接用于简历

**球友局（Ballmate）｜篮球约球与球局管理平台｜个人项目**

**技术栈：** PHP 8.2、Laravel 12、MySQL、Redis、Vue 3、Element Plus。

**项目地址：** [GitHub](https://github.com/songcurry/Golfing-Buddy-Game)

**项目简介：** 面向业余篮球球友的约球平台，提供球局发布、报名候补、自动递补、签到、分队建议、站内通知及 AA 费用记录，采用前后端分离架构。

- 基于 MySQL 事务与行锁实现报名、退出和候补递补，处理重复请求与名额竞争；通过 20 个独立 PHP 进程争抢 2 个名额的测试，最终为 2 人正式报名、18 人候补。
- 引入 Outbox 事务消息表与 Redis 队列，实现报名、递补及开打提醒等站内通知，支持幂等消费、退避重试、过期消息过滤和失败补投。
- 实现球员出勤与 AA 费用统计；通过贪心分配和两两交换生成平衡分队建议，并利用名单快照与哈希识别人员及档案变更。
- 建立 PHPUnit 单元测试、MySQL 集成测试及真实 Redis worker 验证，55 项用例通过；配置 GitHub Actions 执行后端验证与前端构建。

## 简历篇幅有限时

**球友局｜个人篮球约球平台**  
**技术栈：** Laravel、MySQL、Redis、Vue 3、Element Plus。

- 实现报名候补、自动递补、签到、分队与 AA 费用记录；通过事务和行锁处理名额竞争，完成 20 个独立 PHP 进程争抢 2 个名额的正确性验证。
- 采用 Outbox 与 Redis 队列实现可靠站内通知，支持消费幂等、失败重试、补投及过期提醒过滤。
- 实现球员出勤统计与分队快照校验，建立 55 项自动化测试，并配置 GitHub Actions 验证流程。

## 面试可展开的内容

1. **名额与候补一致性：** 所有名单写入先锁定球局记录，再在事务内更新报名。解释为什么单纯先查询人数再插入会出现竞争，以及同一用户重复报名如何处理。
2. **业务与通知一致性：** 业务数据和 Outbox 事件一起提交；扫描器登记租约后入 Redis，消费者按事件行锁与状态实现幂等。解释重试、租约补投、失败恢复和提醒失效的区别。
3. **分队算法：** 球技差优先，其次考虑位置数量与身高差；贪心初始化后做两两交换改进。解释确定性、边界人数以及名单哈希为何包含球员档案。
4. **统计口径：** 出勤率只统计已结束球局中的正式报名，取消与提前退出不计入分母；金额使用整数分，AA 分摊后合计与实际总费用相同。
5. **验证方法：** 区分单元测试、真实 MySQL 联调、多 PHP 进程并发和 Redis worker 验证，能够说明测试输入、断言及临时数据清理范围。

## 维护依据与验证范围

| 简历内容 | 项目依据 |
|---|---|
| 报名、候补与事务行锁 | `backend/app/Logic/Api/GameLogic.php`、`backend/app/Domain/Roster.php` |
| Outbox、Redis、幂等及重试 | `backend/app/Logic/Api/OutboxLogic.php`、`backend/app/Jobs/DeliverInboxNotificationJob.php`、`docs/reliable-notifications.md` |
| 分队与快照校验 | `backend/app/Domain/TeamBalancer.php`、`backend/app/Logic/Api/GameOperationsLogic.php` |
| 出勤及费用统计 | `backend/app/Logic/Api/PlayerLogic.php`、`backend/app/Domain/FeeSplitter.php` |
| 55 项用例和多进程结果 | `docs/verification.md`、`docs/benchmark.md`、`backend/tests/` |
| GitHub Actions 配置 | `.github/workflows/tests.yml`；远程执行状态以仓库 Actions 记录为准 |

当前并发结果来自独立 PHP 进程调用业务 Logic，验证名额和幂等正确性；HTTP QPS、持续吞吐量、线上用户规模与线上可用性暂无测量数据。站内通知已落地，外部短信、邮件和微信通知尚未接入。费用是线下 AA 记录；分队是参考自评资料的启发式建议。

项目采用 AI 辅助开发。个人职责、项目周期与熟练程度应按实际情况填写；正式投递前，应能独立解释和修改简历涉及的核心代码。

后续新增功能或性能测量时，同步更新可直接使用版本、测试数量与证据来源；项目角色和业务指标以实际记录为准。
