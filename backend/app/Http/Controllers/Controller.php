<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Validator;

abstract class Controller extends BaseController
{
    protected array $verifyData = [];

    protected function verify(array $rules, string $method = 'POST'): void
    {
        $input = $method === 'GET' ? request()->query() : request()->all();
        $this->verifyData = Validator::make($input, $rules, [
            'required' => ':attribute 不能为空', 'email' => '请输入有效邮箱',
            'min' => ':attribute 长度或数值过小', 'max' => ':attribute 长度或数值过大',
            'in' => ':attribute 选项无效', 'integer' => ':attribute 必须是整数',
            'confirmed' => '两次密码不一致',
        ])->validate();
    }

    protected function verifyId($id): int
    {
        $data = Validator::make(['id' => $id], ['id' => 'required|integer|min:1'])->validate();

        return (int) $data['id'];
    }

    protected function response($data = null, string $message = '操作成功', int $status = 200)
    {
        return response()->json(['message' => $message, 'data' => $data], $status);
    }

    protected function responseList(LengthAwarePaginator $list)
    {
        return response()->json(['data' => $list->items(), 'meta' => ['page' => $list->currentPage(), 'per_page' => $list->perPage(), 'total' => $list->total(), 'last_page' => $list->lastPage()]]);
    }
}
