<?php

namespace App\Modules\Community\Model;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property int $post_id
 * @property int $user_id
 * @property string $type
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class ReactionModel extends BaseModel
{
    protected $table = 'community_reactions';

    protected $casts = ['id' => 'integer', 'post_id' => 'integer', 'user_id' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
