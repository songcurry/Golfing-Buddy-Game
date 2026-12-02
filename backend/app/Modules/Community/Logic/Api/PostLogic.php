<?php

namespace App\Modules\Community\Logic\Api;

use App\Exceptions\ApiException;
use App\Modules\Community\Model\CommentModel;
use App\Modules\Community\Model\PostModel;
use App\Modules\Community\Model\ReactionModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PostLogic
{
    public static function list(array $data)
    {
        $query = self::query();
        $userId = request()->user()?->id;
        if (! empty($data['scope'])) {
            if (! $userId) {
                throw new ApiException('请先登录', 401);
            }
            if ($data['scope'] === 'mine') {
                $query->where('user_id', $userId);
            } else {
                $query->whereHas('favorites', fn ($q) => $q->where('user_id', $userId));
            }
        }
        foreach (['category', 'city'] as $field) {
            if (! empty($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (! empty($data['q'])) {
            $keyword = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $data['q']).'%';
            $query->where(fn ($q) => $q->where('title', 'like', $keyword)->orWhere('content', 'like', $keyword)->orWhere('court_name', 'like', $keyword)->orWhere('address', 'like', $keyword));
        }

        return self::withStats($query)->orderByDesc('id')->paginate(15)->through(fn ($post) => self::present($post, false));
    }

    public static function detail(int $id): array
    {
        $post = self::withStats(self::query())->find($id) ?? throw new ApiException('帖子不存在或已删除', 404);

        return self::present($post, true);
    }

    public static function store(array $data): array
    {
        $disk = Storage::disk('local');
        $paths = [];
        $images = [];
        try {
            foreach ($data['images'] ?? [] as $file) {
                $path = $disk->putFile('community', $file);
                if (! $path) {
                    throw new ApiException('照片保存失败，请重试', 503);
                }
                $paths[] = $path;
                [$width, $height] = getimagesize($file->getPathname());
                $images[] = ['file' => basename($path), 'width' => $width, 'height' => $height];
            }
            unset($data['images']);

            return DB::transaction(function () use ($data, $images) {
                $post = new PostModel;
                foreach (['city', 'court_name', 'address'] as $field) {
                    $data[$field] = $data[$field] ?? '';
                }
                $data['latitude'] = $data['latitude'] ?? null;
                $data['longitude'] = $data['longitude'] ?? null;
                set_save_data($post, [...$data, 'user_id' => request()->user()->id, 'images_json' => $images]);
                $post->save();

                return ['id' => $post->id];
            }, 3);
        } catch (\Throwable $error) {
            if ($paths) {
                $disk->delete($paths);
            }
            throw $error;
        }
    }

    public static function destroy(int $id): void
    {
        DB::transaction(function () use ($id) {
            $post = self::find($id, true);
            if ($post->user_id !== request()->user()->id) {
                throw new ApiException('只能删除自己的帖子', 403);
            }
            $post->is_on = 0;
            $post->save();
        }, 3);
    }

    public static function comments(int $id)
    {
        self::find($id);

        return CommentModel::where('post_id', $id)->where('is_on', 1)->whereHas('author')->with('author:id,name,position')->orderByDesc('id')->paginate(15)->through(fn ($comment) => self::presentComment($comment));
    }

    public static function comment(array $data, int $id): array
    {
        return DB::transaction(function () use ($data, $id) {
            self::find($id, true);
            $comment = new CommentModel;
            set_save_data($comment, ['post_id' => $id, 'user_id' => request()->user()->id, 'content' => $data['content']]);
            $comment->save();
            $comment->load('author:id,name,position');

            return self::presentComment($comment);
        }, 3);
    }

    public static function destroyComment(int $id, int $commentId): void
    {
        DB::transaction(function () use ($id, $commentId) {
            self::find($id, true);
            $comment = CommentModel::where('post_id', $id)->where('is_on', 1)->lockForUpdate()->find($commentId) ?? throw new ApiException('评论不存在', 404);
            if ($comment->user_id !== request()->user()->id) {
                throw new ApiException('只能删除自己的评论', 403);
            }
            $comment->is_on = 0;
            $comment->save();
        }, 3);
    }

    public static function reaction(int $id, string $type, bool $active): array
    {
        return DB::transaction(function () use ($id, $type, $active) {
            // Every interaction writer locks the post first; duplicate requests reuse one row.
            self::find($id, true);
            $userId = request()->user()->id;
            $reaction = ReactionModel::where('post_id', $id)->where('user_id', $userId)->where('type', $type)->lockForUpdate()->first();
            if ($reaction || $active) {
                $reaction ??= new ReactionModel;
                if (! $reaction->exists || (bool) $reaction->is_on !== $active) {
                    set_save_data($reaction, ['post_id' => $id, 'user_id' => $userId, 'type' => $type, 'is_on' => (int) $active]);
                    $reaction->save();
                }
            }
            $result = self::detail($id);

            return array_intersect_key($result, array_flip(['id', 'likes_count', 'favorites_count', 'comments_count', 'is_liked', 'is_saved']));
        }, 3);
    }

    public static function image(int $id, int $index): string
    {
        $post = self::find($id);
        $image = $post->images_json[$index] ?? null;
        if (! $image) {
            throw new ApiException('照片不存在', 404);
        }
        $file = 'community/'.basename($image['file']);
        $disk = Storage::disk('local');
        if (! $disk->exists($file)) {
            throw new ApiException('照片不存在', 404);
        }

        return $disk->path($file);
    }

    private static function query()
    {
        return PostModel::where('is_on', 1)->whereHas('author');
    }

    private static function find(int $id, bool $lock = false): PostModel
    {
        return self::query()->when($lock, fn ($query) => $query->lockForUpdate())->find($id) ?? throw new ApiException('帖子不存在或已删除', 404);
    }

    private static function withStats($query)
    {
        $userId = request()->user()?->id ?? 0;

        return $query->with('author:id,name,position')->withCount(['likes', 'favorites', 'comments'])->withExists(['likes as is_liked' => fn ($q) => $q->where('user_id', $userId), 'favorites as is_saved' => fn ($q) => $q->where('user_id', $userId)]);
    }

    private static function present(PostModel $post, bool $detail): array
    {
        $result = $post->toArray();
        $result['images'] = array_map(fn ($image, $index) => ['url' => "/api/community/posts/{$post->id}/images/{$index}", 'width' => $image['width'], 'height' => $image['height']], $post->images_json, array_keys($post->images_json));
        $result['is_author'] = request()->user()?->id === $post->user_id;
        $result['is_liked'] = (bool) $post->is_liked;
        $result['is_saved'] = (bool) $post->is_saved;
        if (! $detail) {
            $result['content'] = mb_substr($post->content, 0, 160);
        }

        return $result;
    }

    private static function presentComment(CommentModel $comment): array
    {
        return [...$comment->toArray(), 'is_author' => request()->user()?->id === $comment->user_id];
    }
}
