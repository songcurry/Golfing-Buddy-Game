<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Logic\Admin\ContentLogic;

class ContentController extends Controller
{
    public function list(string $type)
    {
        $this->verify(['q' => 'nullable|string|max:80', 'visibility' => 'nullable|in:visible,hidden', 'user_id' => 'nullable|integer|min:1', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(ContentLogic::list($type, $this->verifyData));
    }

    public function detail(string $type, $id)
    {
        return $this->response(ContentLogic::detail($type, $this->verifyId($id)));
    }

    public function edit(string $type, $id)
    {
        $this->verify(['is_hidden' => 'required|boolean', 'reason' => 'required|string|min:2|max:300', 'control_version' => 'required|integer|min:0']);

        return $this->response(ContentLogic::visibility($type, $this->verifyId($id), $this->verifyData));
    }

    public function image($id, $index)
    {
        return response()->file(ContentLogic::image($this->verifyId($id), (int) $index), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'])->setPrivate();
    }
}
