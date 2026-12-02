<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminRole;
use App\Http\Controllers\Controller;
use App\Logic\Admin\AccountLogic;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function list()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(AccountLogic::list($this->verifyData));
    }

    public function store()
    {
        $this->verify($this->rules(false));

        return $this->response(AccountLogic::save($this->verifyData), '后台账号已创建', 201);
    }

    public function edit($id)
    {
        $this->verify($this->rules(true));

        return $this->response(AccountLogic::save($this->verifyData, $this->verifyId($id)));
    }

    private function rules(bool $editing): array
    {
        return ['username' => ['required', 'string', 'regex:/^[a-zA-Z][a-zA-Z0-9_.-]{2,39}$/'], 'name' => 'required|string|max:32', 'role' => ['required', Rule::in(array_keys(AdminRole::LABELS))], 'is_on' => 'required|boolean', 'password' => ($editing ? 'nullable' : 'required').'|string|min:12|max:72|confirmed', 'reason' => 'required|string|min:2|max:300', 'updated_at' => $editing ? 'required|integer|min:1' : 'prohibited'];
    }
}
