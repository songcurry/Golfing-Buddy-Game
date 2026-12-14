<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminNavigationKind;
use App\Http\Controllers\Controller;
use App\Logic\Admin\NavigationLogic;
use Illuminate\Validation\Rule;

class NavigationController extends Controller
{
    public function list()
    {
        return $this->response(NavigationLogic::list());
    }

    public function store()
    {
        $this->verify($this->rules(false));

        return $this->response(NavigationLogic::save($this->verifyData), '配置已创建', 201);
    }

    public function edit($id)
    {
        $this->verify($this->rules(true));

        return $this->response(NavigationLogic::save($this->verifyData, $this->verifyId($id)));
    }

    public function destroy($id)
    {
        $this->verify(['reason' => 'required|string|min:2|max:300', 'updated_at' => 'required|integer|min:1'], 'DELETE');
        NavigationLogic::destroy($this->verifyData, $this->verifyId($id));

        return $this->response();
    }

    private function rules(bool $editing): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(AdminNavigationKind::LABELS))],
            'parent_id' => 'required|integer|min:0',
            'name' => 'required|string|max:40',
            'code' => ['required', 'string', 'regex:/^[a-z][a-z0-9_.:-]{1,79}$/'],
            'view_key' => 'nullable|string|max:40',
            'binding' => 'nullable|string|max:80',
            'url' => 'nullable|url:http,https|max:500',
            'icon' => 'nullable|string|max:8',
            'sort_order' => 'required|integer|between:-9999,9999',
            'is_enabled' => 'required|boolean',
            'reason' => 'required|string|min:2|max:300',
            'updated_at' => $editing ? 'required|integer|min:1' : 'prohibited',
        ];
    }
}
