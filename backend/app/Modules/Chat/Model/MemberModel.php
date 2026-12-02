<?php

namespace App\Modules\Chat\Model;

use App\Model\BaseModel;
use App\Model\UserModel;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property int $joined_after_message_id
 * @property int $last_read_message_id
 * @property int $joined_at
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class MemberModel extends BaseModel
{
    protected $table = 'chat_members';

    protected $casts = ['id' => 'integer', 'conversation_id' => 'integer', 'user_id' => 'integer', 'joined_after_message_id' => 'integer', 'last_read_message_id' => 'integer', 'joined_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function user()
    {
        return $this->belongsTo(UserModel::class, 'user_id')->where('is_on', 1);
    }
}
