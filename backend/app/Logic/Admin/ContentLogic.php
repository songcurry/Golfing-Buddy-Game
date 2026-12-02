<?php

namespace App\Logic\Admin;

use App\Enums\ConversationType;
use App\Enums\ModerationTarget;
use App\Exceptions\ApiException;
use App\Model\Admin\ContentControlModel;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Community\Model\CommentModel;
use App\Modules\Community\Model\PostModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ContentLogic
{
    public static function query(string $type)
    {
        $model = match ($type) {
            ModerationTarget::POST => PostModel::class, ModerationTarget::COMMENT => CommentModel::class, ModerationTarget::GROUP => ConversationModel::class, default => throw new ApiException('不支持的管理对象')
        };
        $query = $model::withoutGlobalScope('moderation')->where('is_on', 1)->with('moderationControl');
        if ($type === ModerationTarget::GROUP) {
            return $query->where('type', ConversationType::GROUP)->with('owner:id,name,position')->withCount('members');
        }

        return $query->with('author:id,name,position');
    }

    public static function list(string $type, array $data)
    {
        $query = self::query($type);
        if (! empty($data['q'])) {
            $field = match ($type) {
                ModerationTarget::POST => 'title', ModerationTarget::COMMENT => 'content', default => 'name'
            };
            $query->where(fn ($q) => $q->where($field, 'like', '%'.$data['q'].'%')->when(ctype_digit($data['q']), fn ($q) => $q->orWhere('id', $data['q'])));
        }
        if (($data['visibility'] ?? '') === 'hidden') {
            $query->whereHas('moderationControl', fn ($q) => $q->where('is_hidden', 1));
        }
        if (($data['visibility'] ?? '') === 'visible') {
            $query->whereDoesntHave('moderationControl', fn ($q) => $q->where('is_hidden', 1));
        }
        if (! empty($data['user_id'])) {
            $query->where($type === ModerationTarget::GROUP ? 'owner_id' : 'user_id', $data['user_id']);
        }

        return $query->orderByDesc('id')->paginate(20)->through(fn ($row) => self::present($type, $row));
    }

    public static function detail(string $type, int $id): array
    {
        $row = self::query($type)->find($id) ?? throw new ApiException('管理对象不存在或已由用户删除', 404);
        $result = self::present($type, $row);
        if ($type === ModerationTarget::GROUP) {
            $result['members'] = $row->members()->with('user:id,name,position')->get()->map(fn ($member) => ['user' => $member->user?->toArray(), 'is_owner' => $member->user_id === $row->owner_id])->values()->all();
        }

        return $result;
    }

    private static function present(string $type, $row): array
    {
        $control = $row->moderationControl;
        $result = $row->toArray();
        unset($result['moderation_control']);
        if ($type === ModerationTarget::POST) {
            $result['images'] = array_map(fn ($image, $index) => ['url' => "/api/admin/posts/{$row->id}/images/{$index}", 'width' => $image['width'], 'height' => $image['height']], $row->images_json, array_keys($row->images_json));
        }

        return [...$result, 'is_hidden' => $control?->is_hidden ?? false, 'moderation_reason' => $control?->reason ?? '', 'control_version' => $control?->updated_at ?? 0];
    }

    public static function visibility(string $type, int $id, array $data): array
    {
        return DB::transaction(function () use ($type, $id, $data) {
            if ($type === ModerationTarget::COMMENT) {
                $comment = CommentModel::withoutGlobalScope('moderation')->find($id) ?? throw new ApiException('评论不存在', 404);
                PostModel::withoutGlobalScope('moderation')->whereKey($comment->post_id)->lockForUpdate()->first();
            }
            $target = self::query($type)->lockForUpdate()->find($id) ?? throw new ApiException('管理对象不存在或已由用户删除', 404);
            $control = ContentControlModel::where('target_type', $type)->where('target_id', $id)->where('is_on', 1)->lockForUpdate()->first();
            if (($control?->updated_at ?? 0) !== (int) $data['control_version']) {
                throw new ApiException('管理状态已变化，请重新载入', 409);
            }
            $before = ['is_hidden' => $control?->is_hidden ?? false, 'reason' => $control?->reason ?? ''];
            $control ??= new ContentControlModel;
            set_save_data($control, ['target_type' => $type, 'target_id' => $target->id, 'is_hidden' => (bool) $data['is_hidden'], 'reason' => $data['reason'], 'admin_id' => Auth::guard('admin')->id()]);
            $control->save();
            AuditLogic::record(Auth::guard('admin')->user(), $control->is_hidden ? 'content.hide' : 'content.restore', $type, $id, $data['reason'], $before, ['is_hidden' => $control->is_hidden, 'reason' => $control->reason]);

            return self::detail($type, $id);
        }, 3);
    }

    public static function image(int $id, int $index): string
    {
        $post = PostModel::withoutGlobalScope('moderation')->where('is_on', 1)->find($id) ?? throw new ApiException('帖子不存在', 404);
        $image = $post->images_json[$index] ?? null;
        $path = $image ? 'community/'.basename($image['file']) : '';
        if (! $path || ! Storage::disk('local')->exists($path)) {
            throw new ApiException('照片不存在', 404);
        }

        return Storage::disk('local')->path($path);
    }
}
