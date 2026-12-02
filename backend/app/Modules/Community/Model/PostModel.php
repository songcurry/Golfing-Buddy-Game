<?php

namespace App\Modules\Community\Model;

use App\Enums\ModerationTarget;
use App\Enums\PostReactionType;
use App\Model\BaseModel;
use App\Model\UserModel;
use App\Services\Admin\ModeratedContent;

/**
 * @property int $id
 * @property int $user_id
 * @property string $category
 * @property string $title
 * @property string $content
 * @property array $images_json
 * @property string $city
 * @property string $court_name
 * @property string $address
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class PostModel extends BaseModel
{
    use ModeratedContent;

    protected static function moderationType(): string
    {
        return ModerationTarget::POST;
    }

    protected $table = 'community_posts';

    protected $hidden = ['images_json'];

    protected $casts = ['id' => 'integer', 'user_id' => 'integer', 'images_json' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function author()
    {
        return $this->belongsTo(UserModel::class, 'user_id')->where('is_on', 1);
    }

    public function comments()
    {
        return $this->hasMany(CommentModel::class, 'post_id')->where('is_on', 1)->whereHas('author');
    }

    public function likes()
    {
        return $this->hasMany(ReactionModel::class, 'post_id')->where('is_on', 1)->where('type', PostReactionType::LIKE);
    }

    public function favorites()
    {
        return $this->hasMany(ReactionModel::class, 'post_id')->where('is_on', 1)->where('type', PostReactionType::FAVORITE);
    }
}
