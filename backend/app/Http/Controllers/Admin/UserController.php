<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserFeature;
use App\Http\Controllers\Controller;
use App\Logic\Admin\UserLogic;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function list()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'status' => 'nullable|in:active,suspended', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(UserLogic::list($this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(UserLogic::detail($this->verifyId($id)));
    }

    public function edit($id)
    {
        $this->verify(['name' => 'required|string|max:24', 'position' => 'required|in:不限,控球后卫,得分后卫,小前锋,大前锋,中锋', 'is_suspended' => 'required|boolean', 'denied_features' => 'present|array|max:8', 'denied_features.*' => ['required', 'distinct', Rule::in(array_keys(UserFeature::LABELS))], 'reason' => 'required|string|min:2|max:300', 'updated_at' => 'required|integer|min:1', 'access_version' => 'required|integer|min:0']);

        return $this->response(UserLogic::edit($this->verifyId($id), $this->verifyData));
    }
}
