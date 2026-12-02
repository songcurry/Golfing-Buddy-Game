<?php

use App\Enums\AdminRole;
use App\Model\Admin\AdminAccountModel;
use App\Model\Admin\AuditLogModel;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    if (! isset($argv[1]) || config('database.connections.mysql.database') !== $argv[1]) {
        throw new RuntimeException('Pass configured database: php scripts/install-admin.php ballmate [--owner=username]');
    }
    $tables = ['admin_accounts', 'user_access', 'admin_content_controls', 'admin_reports', 'admin_audit_logs'];
    foreach (explode(';', file_get_contents(__DIR__.'/../database/sql/upgrade-admin.sql')) as $sql) {
        $sql = trim($sql);
        if ($sql === '') {
            continue;
        }
        if (! preg_match('/^CREATE TABLE `([a-z_]+)`/', $sql, $matches) || ! in_array($matches[1], $tables, true)) {
            throw new RuntimeException('Unexpected admin schema SQL');
        }
        if (! Schema::hasTable($matches[1])) {
            DB::unprepared($sql);
        }
    }
    $option = $argv[2] ?? '--schema-only';
    if ($option === '--schema-only') {
        echo "Admin schema ready; no administrator accounts created.\n";
        exit(0);
    }
    if (! preg_match('/^--owner=([a-z][a-z0-9_.-]{2,39})$/', $option, $matches)) {
        throw new RuntimeException('Use --schema-only or --owner=initial_username');
    }
    $username = $matches[1];
    $password = Str::random(24);
    DB::transaction(function () use ($username, $password) {
        if (AdminAccountModel::lockForUpdate()->get(['id'])->isNotEmpty()) {
            throw new RuntimeException('Admin accounts already exist; refusing to create another initial owner or reset credentials');
        }
        $admin = AdminAccountModel::create(['username' => $username, 'name' => '超级管理员', 'password' => Hash::make($password), 'role' => AdminRole::OWNER, 'auth_version' => get_msectime(), 'last_login_at' => 0]);
        AuditLogModel::create(['admin_id' => $admin->id, 'admin_name' => $admin->name, 'action' => 'admin.bootstrap', 'target_type' => 'admin', 'target_id' => $admin->id, 'reason' => '通过本机安装命令初始化独立后台', 'before_json' => [], 'after_json' => ['username' => $username, 'role' => AdminRole::OWNER]]);
    });
    echo "Initial administrator created.\nUsername: $username\nPassword: $password\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
