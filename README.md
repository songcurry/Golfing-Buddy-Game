# 球友局 · Ballmate

篮球约球与球局管理平台：组织者发布球局，球友报名或候补，退出自动递补；到场签到，结束后记录比分与线下 AA 费用。

**前后端分目录：Vue 3 + Element Plus + Vite / PHP 8.2 + Laravel 12 + MySQL + Redis。**

## 本轮升级

- **球员中心**：昵称、位置、身高、自评球技、球衣号、城市与介绍；已到场场次、出勤率、组织次数及累计 AA 费用。
- **可靠站内通知**：报名、候补递补、球局取消、结束与开打提醒；未读数、全部已读、消息跳转。
- **平衡分队**：组织者为 2–20 位已签到球友生成等人数分队，参考球技、位置和身高；名单或资料变化后提示历史结果已过期。
- **投递管理**：组织者查看通知待发送、已发送、失败与失效数量，对失败事件安排重试。
- **真实验证**：多进程报名一致性测试，以及真实 Redis worker 的重复消费验证。

## 功能

- 邮箱注册、登录、退出；Session、CSRF 和接口限流。
- 城市、日期、半场/全场、活动强度筛选及分页。
- 发布球局、详情、我的球局与历史记录。
- 报名、候补、退出、自动递补、重复操作幂等。
- 组织者签到、取消、结束、比分与 AA 费用记录。
- 手机和桌面自适应页面；金额按整数分计算，费用分摊总额严格相等。

首版的费用供线下结算，不收取线上支付；球场信息由组织者填写，不代表真实场地预订。

## 目录

```text
ballmate/
├── frontend/                   Vue 3 + Element Plus + Vite
│   ├── src/components/         登录、发布、球局卡片和详情组件
│   ├── src/App.vue             主页面、筛选、会话状态
│   ├── src/api.js              同源 API 与 CSRF token
│   └── public/                 图标等静态文件
├── backend/                    Laravel API
│   ├── app/Http/Controllers/   参数校验与响应
│   ├── app/Logic/Api/          权限、业务编排与事务
│   ├── app/Domain/             名单规则与费用分摊
│   ├── app/Model/              Eloquent 模型与关联
│   ├── app/Enums/              状态、类型常量
│   ├── database/sql/           独立 MySQL 建表 SQL
│   └── tests/                  单元、HTTP 边界、MySQL 联调测试
└── docs/                       接口、可靠性设计与并发验证记录
```

## 启动后端

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

配置 `.env` 的 MySQL 连接，创建独立 `ballmate` 数据库并按顺序导入 `database/sql/schema.sql`、`database/sql/upgrade-v2.sql`。已有首版数据库只导入 `upgrade-v2.sql`。本机两次建表均已执行，原有数据保留。项目不使用 Migration 或 Seeder，不会在启动时自动建表。

```sh
php artisan serve --host=127.0.0.1 --port=8089
```

如果本机默认还是 PHP 7.4，先临时选择已安装的 PHP 8.2：

```sh
export PATH="/usr/local/opt/php@8.2/bin:$PATH"
```

## 运行消息队列

需要 Redis，PHP 通过 Predis 连接，不要求额外安装 PHP Redis 扩展。配置 `.env` 的 `REDIS_HOST`、`REDIS_PORT`、`REDIS_PASSWORD`，以及 `QUEUE_CONNECTION=redis`。

本机开发使用独立的 `127.0.0.1:6388`；其他环境默认端口为 6379。Redis Key 使用 `ballmate_` 前缀。分别在后端目录的两个终端启动：

```sh
php artisan queue:work redis --queue=ballmate_notifications --sleep=1 --tries=3 --timeout=45
```

```sh
php artisan schedule:work
```

调度器每 10 秒扫描待投递事件，每分钟登记开打前 30 分钟内的提醒。生产环境使用进程管理器维持 queue worker，并用 cron 每分钟执行 `php artisan schedule:run`。部署新代码后应重启 worker。

可手动补投：`php artisan ballmate:process-outbox --game-id=球局ID`。修改、重启或清空 Redis 都不会删除 MySQL 中的业务事件；未完成投递会在租约过期后重新入队。

## 启动前端

需要 Node.js 22.12+；在另一个终端运行：

```sh
cd frontend
npm ci
npm run dev
```

打开 http://127.0.0.1:8088 。Vite 将 `/api` 和 `/up` 代理至 `127.0.0.1:8089`，浏览器保持同源 Cookie 登录。前端从 `/api/me` 获取 CSRF token，登录、注册和退出后自动更新。

```sh
npm run build      # 输出到 frontend/dist
npm run preview    # 本地预览构建结果，仍需后端启动
```

生产部署应将前端 `dist` 与后端 `/api` 放在同一站点下，用 Nginx / PHP-FPM 运行后端，Web 根目录指向 `backend/public/`。Vite 的 dev/preview 服务只用于开发和检查。

## 验证

在后端目录运行：

```sh
composer test
BALLMATE_MYSQL_TESTS=1 composer test
BALLMATE_MYSQL_TESTS=1 BALLMATE_CONCURRENCY_TESTS=1 BALLMATE_REDIS_TESTS=1 composer test
```

默认运行 34 项无数据库测试；开启 MySQL 后覆盖资料、统计、通知原子性、重试、权限和分队等业务，共 51 项。开启进程和 Redis 验证后共 **55 项测试**。

事务业务测试结束后回滚；独立进程测试使用带随机标记的临时账号/球局，并仅清理自身创建的数据。并发测试会启动最多 20 个 PHP 进程，仅在专用开发库使用。GitHub Actions 在临时 MySQL + Redis 环境中运行全部测试及前端构建。

详见 [接口文档](docs/api.md)、[设计与学习路线](docs/design.md)、[可靠通知设计](docs/reliable-notifications.md)、[并发验证](docs/benchmark.md)、[验证记录](docs/verification.md)、[简历项目描述](docs/resume.md)。

## 后续迭代

场地维护、查询索引优化、团队联赛与赛事记录。当前消息仅发送到站内收件箱，未对接外部邮件、短信或微信。

本地默认文件缓存和 Session。多实例部署必须使用共享锁与共享 Session；可将 `CACHE_STORE` 和 `SESSION_DRIVER` 设置为 `redis`。`.env`、依赖、构建产物、日志和缓存均排除在 Git 之外；上线使用 HTTPS，设置 `APP_DEBUG=false`、`SESSION_SECURE_COOKIE=true`。
