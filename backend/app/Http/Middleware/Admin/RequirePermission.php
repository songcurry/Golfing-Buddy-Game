<?php

namespace App\Http\Middleware\Admin;

use App\Enums\AdminRole;
use App\Exceptions\ApiException;
use App\Logic\Admin\AuthLogic;
use Closure;

class RequirePermission
{
    public function handle($request, Closure $next, string $permission = '')
    {
        $admin = AuthLogic::current();
        if (! $admin) {
            throw new ApiException('请先登录管理后台', 401);
        }
        if ($permission && ! in_array($permission, AdminRole::PERMISSIONS[$admin->role] ?? [], true)) {
            throw new ApiException('当前管理员没有此管理权限', 403);
        }

        return $next($request);
    }
}
