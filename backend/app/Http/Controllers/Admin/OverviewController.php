<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Logic\Admin\AuditLogic;
use App\Logic\Admin\OverviewLogic;

class OverviewController extends Controller
{
    public function detail()
    {
        return $this->response(OverviewLogic::detail());
    }

    public function logs()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'action' => 'nullable|string|max:40', 'target_type' => 'nullable|in:user,post,comment,game,group,report,admin,role,navigation', 'target_id' => 'nullable|integer|min:1', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(AuditLogic::list($this->verifyData));
    }
}
