<?php

namespace App\Logic\Admin;

use App\Enums\ReportStatus;
use App\Exceptions\ApiException;
use App\Model\Admin\ReportModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReportLogic
{
    public static function list(array $data)
    {
        return self::query()->when(isset($data['q']) && $data['q'] !== '', fn ($q) => $q->where(fn ($q) => $q->where('reason', 'like', '%'.$data['q'].'%')->when(ctype_digit($data['q']), fn ($q) => $q->orWhere('id', $data['q']))))->when(! empty($data['status']), fn ($q) => $q->where('status', $data['status']))->when(! empty($data['target_type']), fn ($q) => $q->where('target_type', $data['target_type']))->when(! empty($data['target_id']), fn ($q) => $q->where('target_id', $data['target_id']))->orderByDesc('id')->paginate(20);
    }

    private static function query()
    {
        return ReportModel::where('is_on', 1)->with('reporter:id,name,position');
    }

    public static function detail(int $id): array
    {
        return (self::query()->find($id) ?? throw new ApiException('举报不存在', 404))->toArray();
    }

    public static function resolve(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $report = ReportModel::where('is_on', 1)->lockForUpdate()->find($id) ?? throw new ApiException('举报不存在', 404);
            if ($report->status !== ReportStatus::PENDING || $report->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('举报已处理或信息已变化，请重新载入', 409);
            }
            $before = $report->only(['status', 'resolution_note']);
            set_save_data($report, ['status' => $data['status'], 'resolution_note' => $data['resolution_note'], 'resolved_at' => get_msectime(), 'admin_id' => Auth::guard('admin')->id()]);
            $report->save();
            AuditLogic::record(Auth::guard('admin')->user(), 'report.resolve', 'report', $id, $data['resolution_note'], $before, $report->only(['status', 'resolution_note', 'target_type', 'target_id']));
        }, 3);
    }
}
