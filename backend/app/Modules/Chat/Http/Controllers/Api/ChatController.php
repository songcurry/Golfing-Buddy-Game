<?php

namespace App\Modules\Chat\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Chat\Logic\Api\ChatLogic;

class ChatController extends Controller
{
    public function players()
    {
        $this->verify(['q' => 'required|string|max:40', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(ChatLogic::players($this->verifyData));
    }

    public function summary()
    {
        return $this->response(ChatLogic::summary());
    }

    public function list()
    {
        $this->verify(['page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(ChatLogic::list());
    }

    public function detail($id)
    {
        return $this->response(ChatLogic::detail($this->verifyId($id)));
    }

    public function direct()
    {
        $this->verify(['user_id' => 'required|integer|min:1']);

        return $this->response(ChatLogic::direct((int) $this->verifyData['user_id']));
    }

    public function store()
    {
        $this->verify(['name' => 'required|string|min:2|max:60', ...$this->memberRules()]);

        return $this->response(ChatLogic::store($this->verifyData), '群聊已创建', 201);
    }

    public function messages($id)
    {
        $this->verify(['after_id' => 'sometimes|integer|min:0|prohibits:before_id', 'before_id' => 'sometimes|integer|min:1|prohibits:after_id'], 'GET');

        return $this->response(ChatLogic::messages($this->verifyData, $this->verifyId($id)));
    }

    public function send($id)
    {
        $this->verify(['body' => 'required|string|max:2000', 'client_id' => 'required|uuid']);

        return $this->response(ChatLogic::send($this->verifyData, $this->verifyId($id)));
    }

    public function read($id)
    {
        $this->verify(['message_id' => 'required|integer|min:0']);

        return $this->response(ChatLogic::read($this->verifyId($id), (int) $this->verifyData['message_id']));
    }

    public function invite($id)
    {
        $this->verify($this->memberRules());

        return $this->response(ChatLogic::invite($this->verifyId($id), $this->verifyData['user_ids']));
    }

    public function remove($id, $userId)
    {
        ChatLogic::remove($this->verifyId($id), $this->verifyId($userId));

        return $this->response();
    }

    public function leave($id)
    {
        ChatLogic::leave($this->verifyId($id));

        return $this->response();
    }

    public function transfer($id)
    {
        $this->verify(['user_id' => 'required|integer|min:1']);

        return $this->response(ChatLogic::transfer($this->verifyId($id), (int) $this->verifyData['user_id']));
    }

    public function edit($id)
    {
        $this->verify(['name' => 'required|string|min:2|max:60']);

        return $this->response(ChatLogic::edit($this->verifyId($id), $this->verifyData['name']));
    }

    public function destroy($id)
    {
        ChatLogic::destroy($this->verifyId($id));

        return $this->response();
    }

    private function memberRules(): array
    {
        return ['user_ids' => 'required|array|min:1|max:49', 'user_ids.*' => 'required|integer|min:1|distinct'];
    }
}
