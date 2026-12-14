<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Logic\Admin\AuthLogic;

class AuthController extends Controller
{
    public function detail()
    {
        $admin = AuthLogic::current();

        return $this->response(['admin' => $admin ? AuthLogic::present($admin) : null, 'metadata' => AuthLogic::metadata($admin), 'csrf_token' => csrf_token()]);
    }

    public function login()
    {
        $this->verify(['username' => ['required', 'string', 'max:40', 'regex:/^[a-zA-Z][a-zA-Z0-9_.-]{2,39}$/'], 'password' => 'required|string|max:72']);
        $admin = AuthLogic::login($this->verifyData);

        return $this->response(['admin' => $admin, 'metadata' => AuthLogic::metadata(AuthLogic::current()), 'csrf_token' => csrf_token()]);
    }

    public function logout()
    {
        AuthLogic::logout();

        return $this->response(['csrf_token' => csrf_token()]);
    }

    public function password()
    {
        $this->verify(['current_password' => 'required|string|max:72', 'password' => 'required|string|min:12|max:72|confirmed|different:current_password']);
        AuthLogic::password($this->verifyData);

        return $this->response(['csrf_token' => csrf_token()], '密码已更新，请重新登录');
    }
}
