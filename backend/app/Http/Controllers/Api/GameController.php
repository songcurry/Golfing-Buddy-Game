<?php

namespace App\Http\Controllers\Api;

use App\Enums\GameFormat;
use App\Enums\GameIntensity;
use App\Http\Controllers\Controller;
use App\Logic\Api\GameLogic;
use Illuminate\Validation\Rule;

class GameController extends Controller
{
    public function list()
    {
        $this->verify(['city' => 'sometimes|string|max:40', 'format' => ['sometimes', Rule::in(GameFormat::ALL)], 'intensity' => ['sometimes', Rule::in(GameIntensity::ALL)], 'date' => 'sometimes|date_format:Y-m-d', 'scope' => 'sometimes|in:mine', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(GameLogic::list($this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(GameLogic::detail($this->verifyId($id)));
    }

    public function store()
    {
        $this->verify($this->gameRules());
        $this->verifyData['description'] = $this->verifyData['description'] ?? '';

        return $this->response(GameLogic::store($this->verifyData), '球局发布成功', 201);
    }

    public function edit($id)
    {
        $id = $this->verifyId($id);
        $this->verify([...$this->gameRules(), 'updated_at' => 'required|integer|min:1|max:4102444800000']);
        $this->verifyData['description'] = $this->verifyData['description'] ?? '';

        return $this->response(GameLogic::edit($this->verifyData, $id), '球局已更新');
    }

    private function gameRules(): array
    {
        return [
            'title' => 'required|string|min:2|max:60', 'city' => 'required|string|max:40',
            'court_name' => 'required|string|max:80', 'address' => 'required|string|max:160',
            'format' => ['required', Rule::in(GameFormat::ALL)], 'intensity' => ['required', Rule::in(GameIntensity::ALL)],
            'capacity' => 'required|integer|min:2|max:100', 'estimated_fee_cents' => 'required|integer|min:0|max:1000000',
            'starts_at' => 'required|integer|min:1|max:4102444800000', 'ends_at' => 'required|integer|min:1|max:4102444800000',
            'signup_deadline' => 'required|integer|min:1|max:4102444800000', 'description' => 'nullable|string|max:2000',
        ];
    }

    public function join($id)
    {
        return $this->response(GameLogic::join($this->verifyId($id)));
    }

    public function leave($id)
    {
        GameLogic::leave($this->verifyId($id));

        return $this->response();
    }

    public function checkIn($id, $userId)
    {
        GameLogic::checkIn($this->verifyId($id), $this->verifyId($userId));

        return $this->response();
    }

    public function cancel($id)
    {
        GameLogic::cancel($this->verifyId($id));

        return $this->response();
    }

    public function finish($id)
    {
        $id = $this->verifyId($id);
        $this->verify(['actual_cost_cents' => 'required|integer|min:0|max:1000000', 'score_a' => 'nullable|required_with:score_b|integer|min:0|max:999', 'score_b' => 'nullable|required_with:score_a|integer|min:0|max:999']);
        GameLogic::finish($this->verifyData, $id);

        return $this->response();
    }
}
