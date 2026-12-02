<?php

namespace App\Logic\Api;

use App\Exceptions\ApiException;
use App\Model\UserModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class AuthLogic
{
    public static function register(array $data): UserModel
    {
        $data['email'] = mb_strtolower(trim($data['email']));

        return Cache::lock('register:'.hash('sha256', $data['email']), 15)->block(5, function () use ($data) {
            if (UserModel::where('email', $data['email'])->where('is_on', 1)->exists()) {
                throw new ApiException('该邮箱已经注册');
            }
            $user = new UserModel;
            set_save_data($user, ['name' => trim($data['name']), 'email' => $data['email'], 'password' => Hash::make($data['password']), 'position' => $data['position'] ?? '不限']);
            $user->save();
            Auth::login($user);
            request()->session()->regenerate();

            return $user;
        });
    }

    public static function login(array $data): UserModel
    {
        if (! Auth::attempt(['email' => mb_strtolower(trim($data['email'])), 'password' => $data['password'], 'is_on' => 1])) {
            throw new ApiException('邮箱或密码不正确', 401);
        }
        if (AccessLogic::forUser(Auth::user())?->is_suspended) {
            self::logout();
            throw new ApiException('账号已停用，请联系管理员', 401);
        }
        request()->session()->regenerate();

        return Auth::user();
    }

    public static function logout(): void
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }
}
