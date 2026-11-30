<?php

namespace App\Logic\Api;

use App\Exceptions\ApiException;
use App\Model\InboxNotificationModel;
use Illuminate\Support\Facades\DB;

class InboxLogic
{
    public static function list(array $data)
    {
        $query = InboxNotificationModel::where('is_on', 1)->where('user_id', request()->user()->id);
        if (($data['unread'] ?? false)) {
            $query->where('read_at', 0);
        }

        return $query->orderByDesc('id')->paginate(15);
    }

    public static function summary(): array
    {
        return ['unread_count' => InboxNotificationModel::where('is_on', 1)->where('user_id', request()->user()->id)->where('read_at', 0)->count()];
    }

    public static function read(int $id): void
    {
        DB::transaction(function () use ($id) {
            $notice = InboxNotificationModel::where('is_on', 1)->where('user_id', request()->user()->id)->lockForUpdate()->find($id);
            if (! $notice) {
                throw new ApiException('通知不存在', 404);
            }
            if (! $notice->read_at) {
                $notice->read_at = get_msectime();
                $notice->save();
            }
        });
    }

    public static function readAll(): void
    {
        InboxNotificationModel::where('is_on', 1)->where('user_id', request()->user()->id)->where('read_at', 0)->update(['read_at' => get_msectime(), 'updated_at' => get_msectime()]);
    }
}
