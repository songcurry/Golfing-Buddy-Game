<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ModerationTarget;
use App\Http\Controllers\Controller;
use App\Logic\Admin\ContentLogic;

class GroupController extends Controller
{
    public function list()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'visibility' => 'nullable|in:visible,hidden', 'user_id' => 'nullable|integer|min:1', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(ContentLogic::list(ModerationTarget::GROUP, $this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(ContentLogic::detail(ModerationTarget::GROUP, $this->verifyId($id)));
    }

    public function edit($id)
    {
        $this->verify(['is_hidden' => 'required|boolean', 'reason' => 'required|string|min:2|max:300', 'control_version' => 'required|integer|min:0']);

        return $this->response(ContentLogic::visibility(ModerationTarget::GROUP, $this->verifyId($id), $this->verifyData));
    }
}
