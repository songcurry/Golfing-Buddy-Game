<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Logic\Api\InboxLogic;

class InboxController extends Controller
{
    public function list()
    {
        $this->verify(['unread' => 'sometimes|boolean', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(InboxLogic::list($this->verifyData));
    }

    public function summary()
    {
        return $this->response(InboxLogic::summary());
    }

    public function read($id)
    {
        InboxLogic::read($this->verifyId($id));

        return $this->response();
    }

    public function readAll()
    {
        InboxLogic::readAll();

        return $this->response();
    }
}
