<?php

namespace App\Modules\Chat\Model;

use App\Enums\ModerationTarget;
use App\Model\BaseModel;
use App\Model\UserModel;
use App\Services\Admin\ModeratedContent;

/**
 * @property int $id
 * @property string $type
 * @property string $direct_key
 * @property string $name
 * @property int $owner_id
 * @property int $last_message_id
 * @property int $last_activity_at
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class ConversationModel extends BaseModel
{
    use ModeratedContent;

    protected static function moderationType(): string
    {
        return ModerationTarget::GROUP;
    }

    protected $table = 'chat_conversations';

    protected $hidden = ['direct_key'];

    protected $casts = ['id' => 'integer', 'owner_id' => 'integer', 'last_message_id' => 'integer', 'last_activity_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function members()
    {
        return $this->hasMany(MemberModel::class, 'conversation_id')->where('is_on', 1);
    }

    public function owner()
    {
        return $this->belongsTo(UserModel::class, 'owner_id')->where('is_on', 1);
    }

    public function messages()
    {
        return $this->hasMany(MessageModel::class, 'conversation_id')->where('is_on', 1);
    }

    public function lastMessage()
    {
        return $this->belongsTo(MessageModel::class, 'last_message_id')->where('is_on', 1);
    }
}
