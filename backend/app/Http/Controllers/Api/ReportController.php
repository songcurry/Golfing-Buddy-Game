<?php

namespace App\Http\Controllers\Api;

use App\Enums\ModerationTarget;
use App\Http\Controllers\Controller;
use App\Logic\Api\ReportLogic;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function store()
    {
        $this->verify(['target_type' => ['required', Rule::in(array_keys(ModerationTarget::LABELS))], 'target_id' => 'required|integer|min:1', 'reason' => 'required|string|min:4|max:500']);

        return $this->response(ReportLogic::store($this->verifyData), '举报已提交，管理员会核实处理');
    }
}
