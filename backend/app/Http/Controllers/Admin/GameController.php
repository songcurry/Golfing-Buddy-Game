<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GameStatus;
use App\Http\Controllers\Controller;
use App\Logic\Admin\GameLogic;
use Illuminate\Validation\Rule;

class GameController extends Controller
{
    public function list()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'status' => ['nullable', Rule::in([GameStatus::OPEN, GameStatus::CANCELLED, GameStatus::FINISHED])], 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(GameLogic::list($this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(GameLogic::detail($this->verifyId($id)));
    }

    public function cancel($id)
    {
        $this->verify(['reason' => 'required|string|min:2|max:300', 'updated_at' => 'required|integer|min:1']);
        GameLogic::cancel($this->verifyId($id), $this->verifyData);

        return $this->response();
    }
}
