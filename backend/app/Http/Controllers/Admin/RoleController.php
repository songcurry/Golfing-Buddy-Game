<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Controllers\Controller;
use App\Logic\Admin\RoleLogic;
use App\Logic\Admin\NavigationLogic;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function list()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(RoleLogic::list($this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(RoleLogic::detail($this->verifyId($id)));
    }

    public function store()
    {
        $this->verify($this->rules(false));

        return $this->response(RoleLogic::save($this->verifyData), '角色已创建', 201);
    }

    public function edit($id)
    {
        $this->verify($this->rules(true));

        return $this->response(RoleLogic::save($this->verifyData, $this->verifyId($id)));
    }

    public function destroy($id)
    {
        $this->verify(['reason' => 'required|string|min:2|max:300', 'updated_at' => 'required|integer|min:1'], 'DELETE');
        RoleLogic::destroy($this->verifyData, $this->verifyId($id));

        return $this->response();
    }

    private function rules(bool $editing): array
    {
        return [
            'code' => $editing ? 'prohibited' : ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,19}$/'],
            'name' => 'required|string|max:32',
            'description' => 'nullable|string|max:200',
            'is_enabled' => 'required|boolean',
            'permissions' => 'present|array|max:500',
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermission::all(true, NavigationLogic::catalog()))],
            'reason' => 'required|string|min:2|max:300',
            'updated_at' => $editing ? 'required|integer|min:1' : 'prohibited',
        ];
    }
}
