<?php

namespace App\Logic\Admin;

use App\Exceptions\ApiException;
use App\Model\GameModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GameLogic
{
    public static function list(array $data)
    {
        return GameModel::where('is_on', 1)->with('organizer:id,name,position')->withCount(['signups' => fn ($q) => $q->where('status', '!=', 'cancelled')])->when(! empty($data['q']), fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$data['q'].'%')->orWhere('court_name', 'like', '%'.$data['q'].'%')->when(ctype_digit($data['q']), fn ($q) => $q->orWhere('id', $data['q']))))->when(! empty($data['status']), fn ($q) => $q->where('status', $data['status']))->orderByDesc('id')->paginate(20);
    }

    public static function detail(int $id): array
    {
        $game = GameModel::where('is_on', 1)->with(['organizer:id,name,position', 'signups.user:id,name,position'])->find($id) ?? throw new ApiException('球局不存在', 404);

        return $game->toArray();
    }

    public static function cancel(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $game = GameModel::where('is_on', 1)->lockForUpdate()->find($id) ?? throw new ApiException('球局不存在', 404);
            if ($game->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('球局信息已变化，请重新载入', 409);
            }
            $before = ['status' => $game->status];
            \App\Logic\Api\GameLogic::cancelByAdmin($id, $data['reason']);
            AuditLogic::record(Auth::guard('admin')->user(), 'game.cancel', 'game', $id, $data['reason'], $before, ['status' => 'cancelled']);
        }, 3);
    }
}
