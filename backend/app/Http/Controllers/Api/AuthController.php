<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Logic\Api\AccessLogic;
use App\Logic\Api\AuthLogic;

class AuthController extends Controller
{
    public function register()
    {
        $this->verify(['name' => 'required|string|max:24', 'email' => 'required|email|max:120', 'password' => 'required|string|min:8|max:72|confirmed', 'position' => 'sometimes|in:控球后卫,得分后卫,小前锋,大前锋,中锋,不限']);
        $user = AuthLogic::register($this->verifyData);

        return $this->response(['user' => AccessLogic::present($user), 'csrf_token' => csrf_token()], '欢迎加入球友局', 201);
    }

    public function login()
    {
        $this->verify(['email' => 'required|email|max:120', 'password' => 'required|string|max:72']);
        $user = AuthLogic::login($this->verifyData);

        return $this->response(['user' => AccessLogic::present($user), 'csrf_token' => csrf_token()]);
    }

    public function detail()
    {
        return $this->response(['user' => AccessLogic::present(request()->user()), 'csrf_token' => csrf_token()]);
    }

    public function logout()
    {
        AuthLogic::logout();

        return $this->response(['csrf_token' => csrf_token()]);
    }
}
