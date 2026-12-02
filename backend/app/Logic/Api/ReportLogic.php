<?php

namespace App\Logic\Api;

use App\Enums\ModerationTarget;
use App\Enums\ReportStatus;
use App\Exceptions\ApiException;
use App\Model\Admin\ReportModel;
use App\Model\GameModel;
use App\Model\UserModel;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Community\Model\CommentModel;
use App\Modules\Community\Model\PostModel;
use Illuminate\Support\Facades\DB;

class ReportLogic
{
    public static function store(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $userId = request()->user()->id;
            UserModel::whereKey($userId)->lockForUpdate()->firstOrFail();
            $target = match ($data['target_type']) {
                ModerationTarget::POST => PostModel::where('is_on', 1)->find($data['target_id']),
                ModerationTarget::COMMENT => CommentModel::where('is_on', 1)->whereHas('post')->find($data['target_id']),
                ModerationTarget::GAME => GameModel::where('is_on', 1)->find($data['target_id']),
                ModerationTarget::GROUP => ConversationModel::where('is_on', 1)->where('type', 'group')->whereHas('members', fn ($q) => $q->where('user_id', $userId))->find($data['target_id']),
            };
            if (! $target) {
                throw new ApiException('举报对象不存在或你无法访问', 404);
            }
            $existing = ReportModel::where('is_on', 1)->where('user_id', $userId)->where('target_type', $data['target_type'])->where('target_id', $data['target_id'])->where('status', ReportStatus::PENDING)->first();
            if ($existing) {
                return ['id' => $existing->id, 'duplicate' => true];
            }
            $report = ReportModel::create([...$data, 'user_id' => $userId, 'status' => ReportStatus::PENDING, 'admin_id' => 0, 'resolution_note' => '', 'resolved_at' => 0]);

            return ['id' => $report->id, 'duplicate' => false];
        }, 3);
    }
}
