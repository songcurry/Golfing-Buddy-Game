<?php

namespace App\Logic\Admin;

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
        $permissions = NavigationLogic::capabilities(RoleLogic::permissions(Auth::guard('admin')->user()));
        $can = fn (string $key) => in_array($key, $permissions, true);
        $start = CarbonImmutable::now(config('app.timezone'))->startOfDay()->subDays(6);
        $trends = [];
        foreach (['users' => UserModel::class, 'posts' => PostModel::class, 'games' => GameModel::class] as $key => $model) {
            $trends[$key] = $can($key) ? $model::where('is_on', 1)->where('created_at', '>=', $start->getTimestampMs())->selectRaw('FLOOR((created_at - ?) / 86400000) as day_index, COUNT(*) as total', [$start->getTimestampMs()])->groupBy('day_index')->pluck('total', 'day_index') : [];
        }
        $days = [];
        for ($index = 0; $index < 7; $index++) {
            $day = ['date' => $start->addDays($index)->format('m-d')];
            foreach (array_keys($trends) as $key) {
                if ($can($key)) {
                    $day[$key] = (int) ($trends[$key][$index] ?? 0);
                }
            }
            $days[] = $day;
        }

        $counts = [];
        if ($can('users')) {
            $counts['users'] = UserModel::where('is_on', 1)->count();
            $counts['suspended_users'] = UserAccessModel::where('is_on', 1)->where('is_suspended', 1)->count();
        }
        if ($can('posts')) {
            $counts['posts'] = PostModel::where('is_on', 1)->count();
        }
        if ($can('games')) {
            $counts['upcoming_games'] = GameModel::where('is_on', 1)->where('status', 'open')->where('ends_at', '>', get_msectime())->count();
        }
        if ($can('groups')) {
            $counts['groups'] = ConversationModel::where('is_on', 1)->where('type', 'group')->count();
        }
        if ($can('reports')) {
            $counts['pending_reports'] = ReportModel::where('is_on', 1)->where('status', ReportStatus::PENDING)->count();
        }

        return ['counts' => $counts, 'days' => $days, 'recent_reports' => $can('reports') ? ReportModel::where('is_on', 1)->where('status', ReportStatus::PENDING)->orderByDesc('id')->limit(5)->get() : [], 'recent_logs' => $can('audit') ? AuditLogModel::where('is_on', 1)->orderByDesc('id')->limit(5)->get(['id', 'admin_name', 'action', 'target_type', 'target_id', 'created_at']) : []];
    }
}
