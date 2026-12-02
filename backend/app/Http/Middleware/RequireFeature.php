<?php

namespace App\Http\Middleware;

use App\Enums\UserFeature;
use App\Exceptions\ApiException;
use App\Logic\Api\AccessLogic;
use Closure;

class RequireFeature
{
    public function handle($request, Closure $next, string $feature)
    {
        $user = $request->user();
        if (! $user) {
            throw new ApiException('请先登录', 401);
        }
        if (in_array($feature, AccessLogic::forUser($user)?->denied_features_json ?? [], true)) {
            throw new ApiException('该账号暂时不能'.(UserFeature::LABELS[$feature] ?? '使用此功能').'，请联系管理员', 403);
        }

        return $next($request);
    }
}
