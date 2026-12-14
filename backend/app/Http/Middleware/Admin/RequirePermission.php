<?php

namespace App\Http\Middleware\Admin;

use App\Exceptions\ApiException;
use App\Logic\Admin\AuthLogic;
use Closure;

class RequirePermission
{
    public function handle($request, Closure $next, string $permission = '')
    {
        if ($permission !== '') {
            return app(VerifyPermissionCode::class)->handle($request, $next, $permission);
        }
        $admin = AuthLogic::current();
        if (! $admin) {
            throw new ApiException('请先登录管理后台', 401);
        }
        return $next($request);
    }
}
