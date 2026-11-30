<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Logic\Api\GameOperationsLogic;

class GameOperationsController extends Controller
{
    public function lineup($id)
    {
        return $this->response(GameOperationsLogic::lineup($this->verifyId($id)));
    }

    public function balance($id)
    {
        return $this->response(GameOperationsLogic::balance($this->verifyId($id)));
    }

    public function deliveries($id)
    {
        return $this->response(GameOperationsLogic::deliveries($this->verifyId($id)));
    }

    public function retry($id, $eventId)
    {
        GameOperationsLogic::retry($this->verifyId($id), $this->verifyId($eventId));

        return $this->response();
    }
}
