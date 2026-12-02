<?php

namespace App\Modules\Region\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Region\Logic\Api\RegionLogic;

class RegionController extends Controller
{
    public function bootstrap()
    {
        return $this->response(RegionLogic::bootstrap());
    }

    public function subtree()
    {
        $this->verify(['parent_code' => ['required', 'string', 'regex:/^[0-9]{6}$/']], 'GET');

        return $this->response(RegionLogic::subtree($this->verifyData['parent_code']));
    }

    public function list()
    {
        $this->verify(['parent_code' => ['nullable', 'string', 'regex:/^(?:[0-9]{2}|[0-9]{4}|[0-9]{6}|[0-9]{9}|[0-9]{12})$/']], 'GET');

        return $this->response(RegionLogic::list($this->verifyData['parent_code'] ?? ''));
    }
}
