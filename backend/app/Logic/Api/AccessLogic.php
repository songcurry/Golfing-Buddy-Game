<?php

namespace App\Logic\Api;

use App\Enums\UserFeature;
use App\Model\Admin\UserAccessModel;
use App\Model\UserModel;

class AccessLogic
{
    public static function forUser(UserModel $user): ?UserAccessModel
    {
        if (! $user->exists) {
            return null;
        }
        $key = 'ballmate.access.'.$user->id;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, UserAccessModel::where('user_id', $user->id)->where('is_on', 1)->first());
        }

        return request()->attributes->get($key);
    }

    public static function present(?UserModel $user): ?array
    {
        if (! $user) {
            return null;
        }
        $access = self::forUser($user);

        return [...$user->toArray(), 'allowed_features' => array_values(array_diff(array_keys(UserFeature::LABELS), $access?->denied_features_json ?? []))];
    }
}
