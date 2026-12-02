<?php

namespace App\Logic\Admin;

use App\Enums\AdminRole;
use App\Enums\ReportStatus;
use App\Model\Admin\AuditLogModel;
use App\Model\Admin\ReportModel;
use App\Model\Admin\UserAccessModel;
use App\Model\GameModel;
use App\Model\UserModel;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Community\Model\PostModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

class OverviewLogic
{
    public static function detail(): array
    {
        $permissions = AdminRole::PERMISSIONS[Auth::guard('admin')->user()->role] ?? [];
        $start = CarbonImmutable::now(config('app.timezone'))->startOfDay()->subDays(6);
        $trends = [];
        foreach ([UserModel::class, PostModel::class, GameModel::class] as $model) {
            $trends[] = $model::where('is_on', 1)->where('created_at', '>=', $start->getTimestampMs())->selectRaw('FLOOR((created_at - ?) / 86400000) as day_index, COUNT(*) as total', [$start->getTimestampMs()])->groupBy('day_index')->pluck('total', 'day_index');
        }
        $days = [];
        for ($index = 0; $index < 7; $index++) {
            $days[] = ['date' => $start->addDays($index)->format('m-d'), 'users' => (int) ($trends[0][$index] ?? 0), 'posts' => (int) ($trends[1][$index] ?? 0), 'games' => (int) ($trends[2][$index] ?? 0)];
        }

        return ['counts' => ['users' => UserModel::where('is_on', 1)->count(), 'suspended_users' => UserAccessModel::where('is_on', 1)->where('is_suspended', 1)->count(), 'posts' => PostModel::where('is_on', 1)->count(), 'upcoming_games' => GameModel::where('is_on', 1)->where('status', 'open')->where('ends_at', '>', get_msectime())->count(), 'groups' => ConversationModel::where('is_on', 1)->where('type', 'group')->count(), 'pending_reports' => ReportModel::where('is_on', 1)->where('status', ReportStatus::PENDING)->count()], 'days' => $days, 'recent_reports' => ! in_array('reports', $permissions, true) ? [] : ReportModel::where('is_on', 1)->where('status', ReportStatus::PENDING)->orderByDesc('id')->limit(5)->get(), 'recent_logs' => ! in_array('audit', $permissions, true) ? [] : AuditLogModel::where('is_on', 1)->orderByDesc('id')->limit(5)->get(['id', 'admin_name', 'action', 'target_type', 'target_id', 'created_at'])];
    }
}
