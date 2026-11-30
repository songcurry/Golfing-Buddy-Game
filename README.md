# 球友局 · Ballmate

篮球约球与球局管理平台：组织者发布球局，球友报名或候补，退出自动递补；到场签到，结束后记录比分与线下 AA 费用。

**前后端分目录：Vue 3 + Element Plus + Vite / PHP 8.2 + Laravel 12 + MySQL。**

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
└── docs/                       接口、设计与验证记录
```

## 启动后端

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

配置 `.env` 的 MySQL 连接，创建独立 `ballmate` 数据库并导入 `database/sql/schema.sql`。本机本次开发已创建三张业务表；其他环境仍需自行导入。项目不使用 Migration 或 Seeder，不会在启动时自动建表。

```sh
php artisan serve --host=127.0.0.1 --port=8089
```

如果本机默认还是 PHP 7.4，先临时选择已安装的 PHP 8.2：

```sh
export PATH="/usr/local/opt/php@8.2/bin:$PATH"
```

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

```sh
cd backend
composer test                  # 28 项无数据库测试；6 项 MySQL 测试默认跳过
BALLMATE_MYSQL_TESTS=1 composer test  # 本地 ballmate 库完成建表后，运行全部 34 项测试
php artisan route:list
vendor/bin/pint --test app bootstrap/app.php bootstrap/providers.php config routes tests public/index.php artisan
```

MySQL 测试在外层事务中创建数据，结束后回滚，不留下测试账号和球局。它们不自动建表，也不替代多 worker 并发压测。GitHub Actions 使用临时 MySQL 执行全部测试，并检查前端构建。

详见 [接口文档](docs/api.md)、[设计与学习路线](docs/design.md)、[验证记录](docs/verification.md)。

## 后续迭代

通知与队列重试、开打提醒、场地维护、并发压测、索引优化。当前尚未实现邮件/短信通知，不需要启动 worker。

本地默认文件缓存和 Session。多实例部署必须使用共享锁与共享 Session；安装 PHP Redis 扩展后可将 `CACHE_STORE` 和 `SESSION_DRIVER` 设置为 `redis`。`.env`、依赖、构建产物、日志和缓存均排除在 Git 之外；上线使用 HTTPS，设置 `APP_DEBUG=false`、`SESSION_SECURE_COOKIE=true`。
