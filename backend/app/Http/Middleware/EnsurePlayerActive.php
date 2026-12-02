<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Logic\Api\AccessLogic;
use App\Logic\Api\AuthLogic;
use Closure;

class EnsurePlayerActive
{
    public function handle($request, Closure $next)
    {
        if ($request->is('api/admin', 'api/admin/*')) {
            return $next($request);
        }
        $user = $request->user();
        if ($user && (($user->exists && ! $user->is_on) || AccessLogic::forUser($user)?->is_suspended)) {
            AuthLogic::logout();
            throw new ApiException('账号已停用，请联系管理员', 401);
        }

        return $next($request);
    }
}
