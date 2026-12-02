<?php

namespace App\Logic\Admin;

use App\Exceptions\ApiException;
use App\Model\Admin\UserAccessModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserLogic
{
    private static function query()
    {
        return UserModel::where('is_on', 1)->with(['profile', 'access'])->withCount('games');
    }

    public static function list(array $data)
    {
        $query = self::query();
        if (! empty($data['q'])) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$data['q'].'%')->orWhere('email', 'like', '%'.$data['q'].'%')->when(ctype_digit($data['q']), fn ($q) => $q->orWhere('id', $data['q'])));
        }
        if (($data['status'] ?? '') === 'suspended') {
            $query->whereHas('access', fn ($q) => $q->where('is_suspended', 1));
        }
        if (($data['status'] ?? '') === 'active') {
            $query->whereDoesntHave('access', fn ($q) => $q->where('is_suspended', 1));
        }

        return $query->orderByDesc('id')->paginate(20)->through(fn ($user) => self::present($user));
    }

    public static function detail(int $id): array
    {
        return self::present(self::query()->find($id) ?? throw new ApiException('球友不存在', 404));
    }

    private static function present(UserModel $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'position' => $user->position, 'city' => $user->profile?->city ?? '', 'created_at' => $user->created_at, 'updated_at' => $user->updated_at, 'games_count' => (int) $user->games_count, 'is_suspended' => $user->access?->is_suspended ?? false, 'denied_features' => $user->access?->denied_features_json ?? [], 'reason' => $user->access?->reason ?? '', 'access_version' => $user->access?->updated_at ?? 0];
    }

    public static function edit(int $id, array $data): array
    {
        return DB::transaction(function () use ($id, $data) {
            $user = UserModel::where('is_on', 1)->lockForUpdate()->find($id) ?? throw new ApiException('球友不存在', 404);
            $access = UserAccessModel::where('user_id', $id)->where('is_on', 1)->lockForUpdate()->first();
            if ($user->updated_at !== (int) $data['updated_at'] || ($access?->updated_at ?? 0) !== (int) $data['access_version']) {
                throw new ApiException('账号信息已变化，请重新打开后再修改', 409);
            }
            $before = ['name' => $user->name, 'position' => $user->position, 'is_suspended' => $access?->is_suspended ?? false, 'denied_features' => $access?->denied_features_json ?? []];
            $denied = $data['denied_features'];
            sort($denied);
            set_save_data($user, ['name' => $data['name'], 'position' => $data['position']]);
            $user->save();
            $access ??= new UserAccessModel;
            set_save_data($access, ['user_id' => $id, 'is_suspended' => (bool) $data['is_suspended'], 'denied_features_json' => $denied, 'reason' => $data['reason']]);
            $access->save();
            AuditLogic::record(Auth::guard('admin')->user(), 'user.access', 'user', $id, $data['reason'], $before, ['name' => $user->name, 'position' => $user->position, 'is_suspended' => $access->is_suspended, 'denied_features' => $denied]);

            return self::detail($id);
        }, 3);
    }
}
