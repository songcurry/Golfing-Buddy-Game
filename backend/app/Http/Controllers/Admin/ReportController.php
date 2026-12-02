<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ModerationTarget;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Logic\Admin\ReportLogic;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function list()
    {
        $this->verify(['q' => 'nullable|string|max:80', 'status' => ['nullable', Rule::in(array_keys(ReportStatus::LABELS))], 'target_type' => ['nullable', Rule::in(array_keys(ModerationTarget::LABELS))], 'target_id' => 'nullable|integer|min:1', 'page' => 'sometimes|integer|min:1|max:10000'], 'GET');

        return $this->responseList(ReportLogic::list($this->verifyData));
    }

    public function detail($id)
    {
        return $this->response(ReportLogic::detail($this->verifyId($id)));
    }

    public function edit($id)
    {
        $this->verify(['status' => ['required', Rule::in([ReportStatus::RESOLVED, ReportStatus::DISMISSED])], 'resolution_note' => 'required|string|min:2|max:500', 'updated_at' => 'required|integer|min:1']);
        ReportLogic::resolve($this->verifyId($id), $this->verifyData);

        return $this->response();
    }
}
