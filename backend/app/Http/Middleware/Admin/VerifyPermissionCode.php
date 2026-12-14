<?php

namespace App\Http\Middleware\Admin;

use App\Exceptions\ApiException;
use App\Logic\Admin\AuthLogic;
use App\Logic\Admin\NavigationLogic;
use App\Logic\Admin\RoleLogic;
use Closure;

class VerifyPermissionCode
{
    public function handle($request, Closure $next, string $code)
    {
        $admin = AuthLogic::current();
        if (! $admin) {
            throw new ApiException('请先登录管理后台', 401);
        }
        if (in_array($code, ['content', 'content.edit'], true)) {
            $code = ($request->route('type') === 'comment' ? 'comments' : 'posts').substr($code, strlen('content'));
        }
        $permission = NavigationLogic::resolveCode($code);
        if (! $permission || ! RoleLogic::allows($admin, $permission)) {
            throw new ApiException('当前管理员没有此权限，或对应栏目、菜单、操作已停用', 403);
        }

        return $next($request);
    }
}
