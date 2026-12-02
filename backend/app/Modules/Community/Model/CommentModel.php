<?php

namespace App\Modules\Community\Model;

use App\Enums\ModerationTarget;
use App\Model\BaseModel;
use App\Model\UserModel;
use App\Services\Admin\ModeratedContent;

/**
 * @property int $id
 * @property int $post_id
 * @property int $user_id
 * @property string $content
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class CommentModel extends BaseModel
{
    use ModeratedContent;

    protected static function moderationType(): string
    {
        return ModerationTarget::COMMENT;
    }

    protected $table = 'community_comments';

    protected $casts = ['id' => 'integer', 'post_id' => 'integer', 'user_id' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function author()
    {
        return $this->belongsTo(UserModel::class, 'user_id')->where('is_on', 1);
    }

    public function post()
    {
        return $this->belongsTo(PostModel::class, 'post_id')->where('is_on', 1);
    }
}
