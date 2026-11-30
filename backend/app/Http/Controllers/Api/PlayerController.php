<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Logic\Api\PlayerLogic;

class PlayerController extends Controller
{
    public function detail()
    {
        return $this->response(PlayerLogic::detail());
    }

    public function edit()
    {
        $this->verify(['name' => 'required|string|max:24', 'position' => 'required|in:控球后卫,得分后卫,小前锋,大前锋,中锋,不限', 'city' => 'nullable|string|max:40', 'height_cm' => 'required|integer|min:130|max:230', 'skill_level' => 'required|integer|min:1|max:5', 'jersey_number' => ['nullable', 'regex:/^\d{1,3}$/'], 'bio' => 'nullable|string|max:300']);
        foreach (['city', 'jersey_number', 'bio'] as $key) {
            $this->verifyData[$key] = $this->verifyData[$key] ?? '';
        }

        return $this->response(['user' => PlayerLogic::edit($this->verifyData)]);
    }
}
